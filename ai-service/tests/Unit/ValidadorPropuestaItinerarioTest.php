<?php

namespace Tests\Unit;

use App\Modules\GeneracionItinerarios\Services\ValidadorPropuestaItinerario;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ValidadorPropuestaItinerarioTest extends TestCase
{
    private const DATOS = [
        'destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10',
        'presupuesto_maximo' => '20.00',
    ];

    public function test_rechaza_ids_inventados_fechas_horarios_costos_y_solapamientos(): void
    {
        $propuesta = $this->propuesta();
        $propuesta['dias'][0]['fecha'] = '2026-12-11';
        $propuesta['dias'][0]['items'][0]['costo_estimado'] = '1.00';
        $propuesta['dias'][0]['items'][1]['hora_inicio'] = '09:30';
        $propuesta['dias'][0]['items'][1]['hora_fin'] = '10:00';
        $propuesta['dias'][0]['items'][] = ['entidad_tipo' => 'atractivo', 'entidad_id' => '999'];
        $contexto = $this->contexto();
        $contexto['atractivos'][1]['horarios'] = ['viernes' => ['abre' => '09:00', 'cierra' => '18:00']];
        $contexto['atractivos'][1]['costo_entrada'] = '15.00';

        try {
            (new ValidadorPropuestaItinerario)->validar($propuesta, self::DATOS, $contexto);
            self::fail('Se esperaba un rechazo de la propuesta.');
        } catch (ValidationException $error) {
            self::assertSame([
                'dias.0.fecha', 'dias.0.items.0.costo_estimado', 'dias.0.items.1.costo_estimado',
                'dias.0.items.1.hora_inicio', 'dias.0.items.1.hora_fin', 'dias.0.items.1.solapamiento',
                'dias.0.items.2.entidad_id', 'presupuesto_maximo', 'costo_total_estimado',
            ], array_keys($error->errors()));
        }
    }

    public function test_recalcula_el_traslado_y_advierte_si_solo_puede_garantizar_la_separacion_minima(): void
    {
        $validador = new ValidadorPropuestaItinerario;
        $propuesta = $this->propuesta();
        $contexto = $this->contexto();
        $contexto['atractivos'][1]['longitud'] = 0.03;

        try {
            $validador->validar($propuesta, self::DATOS, $contexto);
            self::fail('Se esperaba un rechazo por falta de tiempo de traslado.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('dias.0.items.1.desplazamiento', $error->errors());
        }

        $contexto['atractivos'][1]['longitud'] = null;
        $resultado = $validador->validar($propuesta, self::DATOS, $contexto);

        self::assertNull($resultado['dias'][0]['desplazamientos'][0]['tiempo_a_pie_estimado_min']);
        self::assertSame(30, $resultado['dias'][0]['desplazamientos'][0]['minutos_reservados']);
        self::assertSame('DESPLAZAMIENTO_NO_VERIFICABLE', $resultado['advertencias'][0]['codigo']);
    }

    public function test_rechaza_un_dia_con_mas_visitas_que_el_maximo_indicado(): void
    {
        $validador = new ValidadorPropuestaItinerario;

        self::assertSame('20.00', $validador->validar($this->propuesta(), self::DATOS + ['max_visitas_por_dia' => 2], $this->contexto())['costo_total_estimado']);

        try {
            $validador->validar($this->propuesta(), self::DATOS + ['max_visitas_por_dia' => 1], $this->contexto());
            self::fail('Se esperaba un rechazo por superar el máximo de visitas por día.');
        } catch (ValidationException $error) {
            self::assertSame(['dias.0.items' => ['El día supera el máximo de visitas por día indicado.']], $error->errors());
        }
    }

    private function contexto(): array
    {
        $base = [
            'destino_id' => '4', 'estado' => 'activo', 'costo_entrada' => '10.00', 'duracion_estimada_min' => 60,
            'latitud' => 0, 'longitud' => 0, 'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '18:00']],
        ];

        return [
            'destino' => ['id' => '4', 'estado' => 'activo'], 'preferencias' => null,
            'atractivos' => [['id' => '1'] + $base, ['id' => '2'] + $base], 'actividades' => [],
            'reglas_composicion' => [
                'jornada_predeterminada' => ['inicio' => '09:00', 'fin' => '18:00'],
                'duracion_predeterminada_min' => 90, 'separacion_visitas_min' => 30,
            ],
        ];
    }

    private function propuesta(): array
    {
        return [
            'destino_id' => '4', 'presupuesto_maximo_aplicado' => '20.00',
            'costo_total_estimado' => '20.00', 'advertencias' => [],
            'dias' => [['fecha' => '2026-12-10', 'numero_dia' => 1, 'items' => [
                ['entidad_tipo' => 'atractivo', 'entidad_id' => '1', 'hora_inicio' => '09:00', 'hora_fin' => '10:00', 'costo_estimado' => '10.00'],
                ['entidad_tipo' => 'atractivo', 'entidad_id' => '2', 'hora_inicio' => '10:30', 'hora_fin' => '11:30', 'costo_estimado' => '10.00'],
            ]]],
        ];
    }
}
