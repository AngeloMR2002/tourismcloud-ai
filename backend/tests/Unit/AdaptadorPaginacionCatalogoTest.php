<?php

namespace Tests\Unit;

use App\Modules\Actividades\Services\AdaptadorPaginacionCatalogo;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AdaptadorPaginacionCatalogoTest extends TestCase
{
    public function test_convierte_la_respuesta_remota_en_un_paginador(): void
    {
        $respuesta = [
            'current_page' => 2,
            'per_page' => 10,
            'total' => 25,
            'data' => [
                [
                    'id' => '901',
                    'nombre' => 'Actividad remota',
                    'estado' => 'activo',
                    'destino' => [
                        'id' => '801',
                        'nombre' => 'Destino remoto',
                        'estado' => 'activo',
                    ],
                ],
            ],
        ];

        $paginador = (new AdaptadorPaginacionCatalogo())->convertir(
            $respuesta,
            'http://localhost/operador/actividades',
            [
                'buscar' => 'remota',
                'estado' => 'activo',
                'page' => 2,
            ]
        );

        $this->assertInstanceOf(LengthAwarePaginator::class, $paginador);
        $this->assertSame(25, $paginador->total());
        $this->assertSame(10, $paginador->perPage());
        $this->assertSame(2, $paginador->currentPage());
        $this->assertSame(3, $paginador->lastPage());
        $this->assertFalse($paginador->isEmpty());

        $actividad = $paginador->items()[0];

        $this->assertSame('901', $actividad->id);
        $this->assertSame('Actividad remota', $actividad->nombre);
        $this->assertSame('Destino remoto', $actividad->destino->nombre);

        $this->assertStringContainsString(
            'buscar=remota',
            $paginador->url(3)
        );

        $this->assertStringContainsString(
            'estado=activo',
            $paginador->url(3)
        );

        $this->assertStringContainsString(
            'page=3',
            $paginador->url(3)
        );
    }

    public function test_rechaza_respuestas_incompletas(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AdaptadorPaginacionCatalogo())->convertir(
            [
                'current_page' => 1,
                'per_page' => 10,
                'total' => 1,
                'data' => [
                    [
                        'id' => '901',
                        'nombre' => 'Actividad sin destino',
                    ],
                ],
            ],
            'http://localhost/operador/actividades'
        );
    }

    public function test_admite_un_listado_vacio(): void
    {
        $paginador = (new AdaptadorPaginacionCatalogo())->convertir(
            [
                'current_page' => 1,
                'per_page' => 10,
                'total' => 0,
                'data' => [],
            ],
            'http://localhost/operador/actividades'
        );

        $this->assertTrue($paginador->isEmpty());
        $this->assertSame(0, $paginador->total());
    }
}