<?php

namespace App\Modules\Itinerarios\Services;

use App\Services\ClienteItinerary;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class AceptarPropuestaIA
{
    public function __construct(private readonly ClienteItinerary $itinerarios) {}

    public function aceptar(Request $request, string $id): array
    {
        abort_unless($this->itinerarios->usuario()->isTurista(), 403);
        $datos = $request->validate([
            'aceptada' => ['required', 'boolean:strict', 'accepted'],
            'nombre' => ['required', 'string', 'max:150'],
            'costos_estimados' => ['sometimes', 'array', 'list'],
            'costos_estimados.*' => ['required', 'array:numero_dia,numero_visita,costo_estimado'],
            'costos_estimados.*.numero_dia' => ['required', 'integer:strict', 'min:1'],
            'costos_estimados.*.numero_visita' => ['required', 'integer:strict', 'min:1'],
            'costos_estimados.*.costo_estimado' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ]);

        $propuesta = $this->obtenerPropuesta($request, $id);
        $dias = array_map(fn (array $dia): array => ['fecha' => $dia['fecha'], 'items' => $dia['items']], $propuesta['dias']);

        foreach ($datos['costos_estimados'] ?? [] as $indice => $estimacion) {
            $dia = $estimacion['numero_dia'] - 1;
            $visita = $estimacion['numero_visita'] - 1;
            $item = $dias[$dia]['items'][$visita] ?? [];
            if (! array_key_exists('costo_estimado', $item) || $item['costo_estimado'] !== null) {
                throw ValidationException::withMessages([
                    "costos_estimados.$indice" => 'El importe debe corresponder a una visita de la propuesta cuyo costo esté pendiente y aparecer una sola vez.',
                ]);
            }

            $dias[$dia]['items'][$visita]['costo_estimado'] = $estimacion['costo_estimado'];
        }

        return $this->itinerarios->enviar('POST', '/api/turista/itinerarios/propuestas/aceptar', [
            'propuesta_id' => $id,
            'nombre' => $datos['nombre'],
            'destino_id' => $propuesta['destino_id'],
            'presupuesto_maximo_aplicado' => $propuesta['presupuesto_maximo_aplicado'],
            'dias' => $dias,
        ]);
    }

    private function obtenerPropuesta(Request $request, string $id): array
    {
        $url = config('services.ai.url');
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        abort_unless(is_array($origen)
            && ! isset($origen['user']) && ! isset($origen['pass']) && ! isset($origen['query']) && ! isset($origen['fragment'])
            && in_array($origen['path'] ?? '', ['', '/'], true)
            && (($origen['scheme'] ?? '') === 'https' || (
                ($origen['scheme'] ?? '') === 'http' && app()->environment(['local', 'testing'])
                && in_array($origen['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            )), 503, 'El servicio de IA no está configurado.');

        $nombre = config('session.cookie');
        $patron = '/(?:^|;\s*)'.preg_quote($nombre, '/').'=([^;\s,]+)(?:;|$)/';
        abort_unless(preg_match($patron, (string) $request->header('Cookie'), $cookie) === 1, 401);
        try {
            $respuesta = Http::acceptJson()->withHeaders(['Cookie' => $nombre.'='.$cookie[1]])
                ->withoutRedirecting()->connectTimeout(3)->timeout(10)
                ->get(rtrim($url, '/').'/api/ia/itinerarios/propuestas/'.$id);
        } catch (ConnectionException) {
            abort(503, 'El servicio de IA no está disponible.');
        }

        abort_if(in_array($respuesta->status(), [401, 403, 404], true), $respuesta->status());
        $propuesta = $respuesta->json('data');
        abort_unless($respuesta->ok() && is_array($propuesta)
            && isset($propuesta['destino_id']) && is_array($propuesta['dias'] ?? null)
            && array_key_exists('presupuesto_maximo_aplicado', $propuesta), 503, 'No se pudo recuperar la propuesta.');

        return $propuesta;
    }
}
