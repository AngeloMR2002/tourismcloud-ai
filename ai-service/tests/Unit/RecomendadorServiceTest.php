<?php

namespace Tests\Unit;

use App\Modules\GeneracionItinerarios\Services\RecomendadorService;
use PHPUnit\Framework\TestCase;

class RecomendadorServiceTest extends TestCase
{
    public function test_prioriza_coincidencias_distintas_y_conserva_alternativas_del_destino(): void
    {
        $lugar = ['destino_id' => '4', 'estado' => 'activo'];
        $contexto = [
            'destino' => ['id' => 4],
            'preferencias' => ['categorias' => [['id' => '2'], ['id' => '5']]],
            'atractivos' => [
                ['id' => '7', 'categorias' => [['id' => 5], ['id' => 2]], 'costo_entrada' => '20.00'] + $lugar,
                ['id' => '8', 'destino_id' => '9'] + $lugar,
            ],
            'actividades' => [
                ['id' => 7, 'categorias' => [['id' => '5'], ['id' => '5']]] + $lugar,
                ['id' => 9, 'estado' => 'inactivo'] + $lugar,
            ],
            'establecimientos' => [['id' => '10'] + $lugar],
            'rutas' => [['id' => '11'] + $lugar],
        ];
        $servicio = new RecomendadorService;

        $resultado = $servicio->seleccionar($contexto);

        self::assertSame(['atractivo', 'actividad', 'establecimiento'], array_column($resultado, 'entidad_tipo'));
        self::assertSame(['7', '7', '10'], array_column($resultado, 'entidad_id'));
        self::assertSame([2, 1, 0], array_column($resultado, 'coincidencias_categorias'));
        self::assertSame('20.00', $resultado[0]['costo_entrada']);

        $explicitas = $servicio->seleccionar($contexto, [5, '5']);
        self::assertSame('actividad', $explicitas[0]['entidad_tipo']);
        self::assertSame([1, 1, 0], array_column($explicitas, 'coincidencias_categorias'));

        self::assertSame([0, 0, 0], array_column($servicio->seleccionar($contexto, []), 'coincidencias_categorias'));
    }
}
