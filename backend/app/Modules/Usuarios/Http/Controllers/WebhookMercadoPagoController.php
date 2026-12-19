<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Services\SuscripcionesMercadoPago;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Avisos de Mercado Pago sobre suscripciones (ruta pública, sin sesión ni CSRF). Solo se aceptan con la firma
 * correcta; el aviso únicamente indica qué consultar, y el estado real se lee de la API.
 */
class WebhookMercadoPagoController extends Controller
{
    public function __construct(private readonly SuscripcionesMercadoPago $suscripciones) {}

    public function __invoke(Request $request): Response
    {
        $consulta = self::consultaLiteral((string) $request->server('QUERY_STRING'));
        $dataId = $consulta['data.id'] ?? $consulta['id'] ?? '';
        $tipo = $consulta['type'] ?? $consulta['topic'] ?? (string) $request->input('type');

        if (! $this->suscripciones->firmaValida($request->header('x-signature'), $request->header('x-request-id'), $dataId)) {
            Log::warning('Aviso de Mercado Pago rechazado: firma inválida o webhook sin configurar.', ['tipo' => $tipo]);

            return response('', 401);
        }

        try {
            match ($dataId === '' ? '' : $tipo) {
                'subscription_preapproval' => $this->suscripciones->sincronizar($dataId),
                'subscription_authorized_payment' => $this->suscripciones->sincronizarCobro($dataId),
                default => null,
            };
        } catch (ConnectionException|RequestException $error) {
            // Mercado Pago reintenta los avisos que no reciben 2xx.
            Log::warning('No se pudo sincronizar la suscripción con Mercado Pago.', ['tipo' => $tipo, 'error' => $error->getMessage()]);

            return response('', 503);
        }

        return response('', 200);
    }

    /**
     * Parámetros de la URL tal como llegan: PHP convierte «data.id» en «data_id» y Laravel lee los puntos como
     * anidación, pero la firma usa el nombre original.
     *
     * @return array<string, string>
     */
    private static function consultaLiteral(string $consulta): array
    {
        $parametros = [];
        foreach (explode('&', $consulta) as $par) {
            if ($par === '') {
                continue;
            }
            [$clave, $valor] = array_pad(explode('=', $par, 2), 2, '');
            $parametros[urldecode($clave)] = urldecode($valor);
        }

        return $parametros;
    }
}
