<?php

namespace App\Modules\Usuarios\Services;

use App\Modules\Usuarios\Models\Organizacion;
use App\Services\DirectorioEmpresas;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Suscripción mensual del plan Pro con Mercado Pago (API de suscripciones sin plan asociado, «preapproval»).
 *
 * La empresa paga en la página de Mercado Pago; el plan cambia solo al sincronizar con la API: tras el aviso del
 * webhook (con firma verificada) o al volver de la página de pago. Nunca se confía en el contenido del aviso:
 * siempre se consulta la suscripción, así que repetir un aviso no tiene efecto doble.
 */
class SuscripcionesMercadoPago
{
    /** Días que el plan Pro sigue vigente después de la fecha de cobro, mientras Mercado Pago reintenta. */
    public const int DIAS_DE_GRACIA = 3;

    public const string MONEDA = 'PEN';

    public const array ESTADOS = ['pending', 'authorized', 'paused', 'cancelled'];

    private const string PREFIJO_REFERENCIA = 'organizacion-';

    public function __construct(private readonly DirectorioEmpresas $directorio) {}

    public function disponible(): bool
    {
        return filled(config('services.mercadopago.access_token'));
    }

    /**
     * Crea la suscripción pendiente de pago y devuelve la URL de la página de pago de Mercado Pago.
     * El correo debe ser el de la cuenta de Mercado Pago que pagará (en pruebas, el del comprador de prueba).
     */
    public function iniciar(Organizacion $empresa, string $correoPagador, string $urlRetorno): string
    {
        $suscripcion = $this->api()
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post('/preapproval', [
                'reason' => 'TourismCloud AI · Plan Pro',
                'external_reference' => self::PREFIJO_REFERENCIA.$empresa->id,
                'payer_email' => $correoPagador,
                'back_url' => $urlRetorno,
                'auto_recurring' => [
                    'frequency' => 1,
                    'frequency_type' => 'months',
                    'transaction_amount' => Organizacion::PRECIO_PRO,
                    'currency_id' => self::MONEDA,
                ],
                'status' => 'pending',
            ])->throw()->json();

        $urlPago = (string) ($suscripcion['init_point'] ?? '');
        if (! is_string($suscripcion['id'] ?? null) || ! str_starts_with($urlPago, 'https://')) {
            throw new \UnexpectedValueException('Mercado Pago no devolvió la suscripción esperada.');
        }

        // Una suscripción pendiente anterior (pago abandonado) se reemplaza: solo cuenta la última.
        $empresa->update(['mp_suscripcion_id' => $suscripcion['id'], 'mp_suscripcion_estado' => 'pending', 'mp_proximo_cobro_el' => null]);

        return $urlPago;
    }

    /**
     * Consulta la suscripción en Mercado Pago y actualiza la empresa. Con la suscripción autorizada, el plan Pro
     * rige hasta el próximo cobro más los días de gracia; cancelada o pausada, se conserva lo ya pagado.
     */
    public function sincronizar(string $suscripcionId): ?Organizacion
    {
        $suscripcion = $this->api()->get('/preapproval/'.rawurlencode($suscripcionId))->throw()->json();
        $empresaId = self::empresaDeReferencia($suscripcion['external_reference'] ?? null);
        $estado = $suscripcion['status'] ?? null;

        // Solo cuentan las suscripciones que crea esta aplicación: de una empresa, por el precio y la moneda del plan.
        if ($empresaId === null || ! in_array($estado, self::ESTADOS, true) || ! is_string($suscripcion['id'] ?? null)
            || ! self::importeCorrecto($suscripcion)) {
            return null;
        }

        // El plan decide la apariencia del portal: la caché de portales se renueva al cambiar.
        $resultado = DB::transaction(function () use ($suscripcion, $empresaId, $estado): ?Organizacion {
            $empresa = Organizacion::query()->lockForUpdate()->find($empresaId);
            // Una suscripción antigua (reemplazada) solo vuelve a contar si quedó autorizada.
            if ($empresa === null || ($empresa->mp_suscripcion_id !== $suscripcion['id'] && $estado !== 'authorized')) {
                return $empresa;
            }

            $proximoCobro = isset($suscripcion['next_payment_date']) ? Carbon::parse($suscripcion['next_payment_date'])->startOfDay() : null;
            $cambios = [
                'mp_suscripcion_id' => $suscripcion['id'],
                'mp_suscripcion_estado' => $estado,
                'mp_proximo_cobro_el' => $estado === 'authorized' ? $proximoCobro?->toDateString() : null,
            ];

            if ($estado === 'authorized') {
                $hasta = ($proximoCobro ?? now()->startOfDay()->addMonth())->addDays(self::DIAS_DE_GRACIA);
                if ($empresa->plan === 'pro' && $empresa->plan_vence_el !== null && $empresa->plan_vence_el->gt($hasta)) {
                    $hasta = $empresa->plan_vence_el;
                }
                $cambios += ['plan' => 'pro', 'plan_vence_el' => $hasta->toDateString()];
            }

            $empresa->update($cambios);

            return $empresa;
        });
        $this->directorio->olvidar();

        return $resultado;
    }

    /** Aviso de un cobro mensual: se sincroniza la suscripción a la que pertenece. */
    public function sincronizarCobro(string $cobroId): ?Organizacion
    {
        $cobro = $this->api()->get('/authorized_payments/'.rawurlencode($cobroId))->throw()->json();

        return is_string($cobro['preapproval_id'] ?? null) ? $this->sincronizar($cobro['preapproval_id']) : null;
    }

    /** Cancela los cobros futuros; el plan Pro sigue hasta el final del periodo ya pagado. */
    public function cancelar(Organizacion $empresa): void
    {
        $this->api()->put('/preapproval/'.rawurlencode($empresa->mp_suscripcion_id), ['status' => 'cancelled'])->throw();
        $this->sincronizar($empresa->mp_suscripcion_id);
    }

    /**
     * Firma del aviso: HMAC-SHA256, con la clave secreta del webhook, de «id:{data.id};request-id:{x-request-id};ts:{ts};»
     * (data.id de la URL y en minúsculas; las partes sin valor se omiten), comparado con «v1» de x-signature.
     */
    public function firmaValida(?string $firma, ?string $idPeticion, string $dataId): bool
    {
        $secreto = (string) config('services.mercadopago.webhook_secret');
        if ($secreto === '' || blank($firma)) {
            return false;
        }

        $partes = [];
        foreach (explode(',', $firma) as $parte) {
            [$clave, $valor] = array_pad(explode('=', trim($parte), 2), 2, '');
            $partes[$clave] = $valor;
        }
        if (($partes['ts'] ?? '') === '' || ($partes['v1'] ?? '') === '') {
            return false;
        }

        $manifiesto = ($dataId !== '' ? 'id:'.Str::lower($dataId).';' : '')
            .(filled($idPeticion) ? 'request-id:'.$idPeticion.';' : '')
            .'ts:'.$partes['ts'].';';

        return hash_equals(hash_hmac('sha256', $manifiesto, $secreto), Str::lower($partes['v1']));
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl((string) config('services.mercadopago.url'))
            ->withToken((string) config('services.mercadopago.access_token'))
            ->acceptJson()->asJson()
            ->connectTimeout(5)->timeout(15);
    }

    private static function empresaDeReferencia(mixed $referencia): ?int
    {
        return is_string($referencia) && preg_match('/\A'.self::PREFIJO_REFERENCIA.'([1-9][0-9]{0,18})\z/', $referencia, $coincidencia) === 1
            ? (int) $coincidencia[1] : null;
    }

    /** @param array<string, mixed> $suscripcion */
    private static function importeCorrecto(array $suscripcion): bool
    {
        $cobro = $suscripcion['auto_recurring'] ?? [];

        return ($cobro['currency_id'] ?? null) === self::MONEDA
            && (float) ($cobro['transaction_amount'] ?? 0) === (float) Organizacion::PRECIO_PRO;
    }
}
