<?php

namespace Tests\Unit;

use App\Modules\Actividades\Services\DatosActualizacionActividadCatalogo;
use PHPUnit\Framework\TestCase;

final class DatosActualizacionActividadCatalogoTest extends TestCase
{
    public function test_conserva_los_campos_permitidos_para_json(): void
    {
        $datos = [
            'destino_id' => 801,
            'nombre' => 'Paseo turístico',
            'descripcion' => 'Recorrido guiado',
            'categorias' => [11, 12],
            'costo' => '35.50',
            'duracion_estimada_min' => 120,
            'latitud' => '-9.085',
            'longitud' => '-78.565',
            'estado' => 'activo',
        ];

        $resultado = (new DatosActualizacionActividadCatalogo)
            ->preparar($datos);

        self::assertSame([
            'destino_id' => '801',
            'nombre' => 'Paseo turístico',
            'descripcion' => 'Recorrido guiado',
            'categorias' => ['11', '12'],
            'costo' => '35.50',
            'duracion_estimada_min' => 120,
            'latitud' => '-9.085',
            'longitud' => '-78.565',
            'estado' => 'activo',
        ], $resultado);
    }

    public function test_excluye_campos_de_transporte_y_portada(): void
    {
        $resultado = (new DatosActualizacionActividadCatalogo)
            ->preparar([
                'nombre' => 'Paseo actualizado',
                'imagen_portada' => 'archivo-no-permitido',
                'quitar_portada' => '1',
                '_token' => 'token-csrf',
                '_method' => 'PATCH',
                'campo_desconocido' => 'valor',
            ]);

        self::assertSame([
            'nombre' => 'Paseo actualizado',
        ], $resultado);

        self::assertArrayNotHasKey('imagen_portada', $resultado);
        self::assertArrayNotHasKey('quitar_portada', $resultado);
        self::assertArrayNotHasKey('_token', $resultado);
        self::assertArrayNotHasKey('_method', $resultado);
        self::assertArrayNotHasKey('campo_desconocido', $resultado);
    }

    public function test_no_inventa_campos_ausentes(): void
    {
        $resultado = (new DatosActualizacionActividadCatalogo)
            ->preparar([
                'nombre' => 'Actividad actualizada',
            ]);

        self::assertSame([
            'nombre' => 'Actividad actualizada',
        ], $resultado);
    }

    public function test_normaliza_coordenadas_y_conserva_valores_nulos(): void
    {
        $resultado = (new DatosActualizacionActividadCatalogo)
            ->preparar([
                'destino_id' => 801,
                'categorias' => null,
                'costo' => 35,
                'descripcion' => null,
                'duracion_estimada_min' => null,
                'latitud' => -9.085,
                'longitud' => -78.565,
            ]);

        self::assertSame([
            'destino_id' => '801',
            'categorias' => [],
            'costo' => '35',
            'descripcion' => null,
            'duracion_estimada_min' => null,
            'latitud' => '-9.085',
            'longitud' => '-78.565',
        ], $resultado);
    }
}