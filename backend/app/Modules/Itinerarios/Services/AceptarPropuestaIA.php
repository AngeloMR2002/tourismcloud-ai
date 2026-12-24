<?php

namespace App\Modules\Itinerarios\Services;

use App\Services\ClienteIA;
use App\Services\ClienteItinerary;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AceptarPropuestaIA
{
    /** Reglas del cuerpo. Públicas para generar con ellas el contrato OpenAPI. */
    public const array REGLAS = [
        'aceptada' => ['required', 'boolean:strict', 'accepted'],
        'nombre' => ['required', 'string', 'max:150'],
        'costos_estimados' => ['sometimes', 'array', 'list'],
        'costos_estimados.*' => ['required', 'array:numero_dia,numero_visita,costo_estimado'],
        'costos_estimados.*.numero_dia' => ['required', 'integer:strict', 'min:1'],
        'costos_estimados.*.numero_visita' => ['required', 'integer:strict', 'min:1'],
        'costos_estimados.*.costo_estimado' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
    ];

    public function __construct(
        private readonly ClienteItinerary $itinerarios,
        private readonly ClienteIA $ia,
    ) {}

    /**
     * @return array{data: array<string, mixed>} El itinerario guardado, tal como lo devuelve itinerary-service.
     */
    public function aceptar(Request $request, string $id): array
    {
        abort_unless($this->itinerarios->usuario()->isTurista(), 403);
        $datos = $request->validate(self::REGLAS);

        $propuesta = $this->obtenerPropuesta($id);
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

    private function obtenerPropuesta(string $id): array
    {
        $propuesta = $this->ia->enviar('GET', '/api/ia/itinerarios/propuestas/'.$id)['data'] ?? null;
        abort_unless(is_array($propuesta)
            && isset($propuesta['destino_id']) && is_array($propuesta['dias'] ?? null)
            && array_key_exists('presupuesto_maximo_aplicado', $propuesta), 503, 'No se pudo recuperar la propuesta.');

        return $propuesta;
    }
}
