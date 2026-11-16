<?php

namespace Tests\Unit;

use App\Modules\Actividades\Services\AdaptadorActividadCatalogo;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use stdClass;

class AdaptadorActividadCatalogoTest extends TestCase
{
    public function test_convierte_actividad_remota_para_el_formulario(): void
    {
        $datos = [
            'id' => '901',
            'nombre' => 'Paseo turístico',
            'destino_id' => '801',
            'descripcion' => 'Recorrido guiado',
            'estado' => 'activo',
            'categorias' => [
                ['id' => '11', 'nombre' => 'Aventura'],
                ['id' => '12', 'nombre' => 'Cultura'],
            ],
        ];

        $actividad = (new AdaptadorActividadCatalogo())->convertir($datos);

        $this->assertInstanceOf(stdClass::class, $actividad);
        $this->assertSame('901', $actividad->id);
        $this->assertSame('Paseo turístico', $actividad->nombre);
        $this->assertSame('801', $actividad->destino_id);
        $this->assertSame('Recorrido guiado', $actividad->descripcion);

        $this->assertInstanceOf(Collection::class, $actividad->categorias);

        $this->assertSame(
            ['11', '12'],
            $actividad->categorias->pluck('id')->all()
        );

        $this->assertSame(
            'Aventura',
            $actividad->categorias->first()->nombre
        );
    }

    public function test_admite_actividad_sin_categorias(): void
    {
        $actividad = (new AdaptadorActividadCatalogo())->convertir([
            'id' => '902',
            'nombre' => 'Actividad sin categorías',
            'destino_id' => '801',
            'categorias' => [],
        ]);

        $this->assertTrue($actividad->categorias->isEmpty());
        $this->assertSame([], $actividad->categorias->pluck('id')->all());
    }

    public function test_rechaza_actividad_sin_destino(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AdaptadorActividadCatalogo())->convertir([
            'id' => '903',
            'nombre' => 'Actividad incompleta',
            'categorias' => [],
        ]);
    }

    public function test_rechaza_categorias_invalidas(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AdaptadorActividadCatalogo())->convertir([
            'id' => '904',
            'nombre' => 'Actividad inválida',
            'destino_id' => '801',
            'categorias' => [
                ['nombre' => 'Categoría sin identificador'],
            ],
        ]);
    }
}