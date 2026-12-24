<?php

namespace Tests\Unit;

use App\Modules\Actividades\Services\AdaptadorActividadCatalogo;
use App\Modules\Actividades\Services\ClienteCatalogoActividades;
use App\Modules\Actividades\Services\DatosEdicionActividadCatalogo;
use App\Modules\Actividades\Services\FirmadorIdentidadCatalogo;
use Illuminate\Http\Client\Request as PeticionSaliente;
use Illuminate\Support\Facades\Http;

final class DatosEdicionActividadCatalogoTest extends CatalogoAisladoTestCase
{
    public function test_prepara_la_edicion_desde_catalogo(): void
    {
        Http::fake([
            'https://catalogo.test/api/operador/actividades/901' =>
                Http::response(['data' => [
                    'id' => '901',
                    'nombre' => 'Paseo turístico',
                    'destino_id' => '801',
                    'categorias' => [
                        ['id' => '11', 'nombre' => 'Aventura'],
                    ],
                ]], 200),

            'https://catalogo.test/api/operador/actividades/destinos' =>
                Http::response(['data' => [
                    ['id' => '801', 'nombre' => 'Destino actual', 'estado' => 'inactivo'],
                    ['id' => '802', 'nombre' => 'Destino disponible', 'estado' => 'activo'],
                    ['id' => '803', 'nombre' => 'Otro inactivo', 'estado' => 'inactivo'],
                ]], 200),

            'https://catalogo.test/api/operador/actividades/categorias' =>
                Http::response(['data' => [
                    ['id' => '11', 'nombre' => 'Aventura'],
                    ['id' => '12', 'nombre' => 'Cultura'],
                ]], 200),
        ]);

        $servicio = new DatosEdicionActividadCatalogo(
            new ClienteCatalogoActividades(new FirmadorIdentidadCatalogo),
            new AdaptadorActividadCatalogo
        );

        $datos = $servicio->obtener(
            $this->peticion($this->operador()),
            '901'
        );

        self::assertSame('901', $datos['actividad']->id);
        self::assertSame('Paseo turístico', $datos['actividad']->nombre);
        self::assertSame(
            ['11'],
            $datos['actividad']->categorias->pluck('id')->all()
        );

        self::assertSame(
            ['801', '802'],
            $datos['destinos']->pluck('id')->all()
        );

        self::assertSame(
            ['11', '12'],
            $datos['categorias']->pluck('id')->all()
        );

        Http::assertSentCount(3);

        $rutas = [
            '/api/operador/actividades/901',
            '/api/operador/actividades/destinos',
            '/api/operador/actividades/categorias',
        ];

        foreach ($rutas as $ruta) {
            Http::assertSent(function (PeticionSaliente $peticion) use ($ruta): bool {
                if ($peticion->url() !== 'https://catalogo.test'.$ruta) {
                    return false;
                }

                self::assertSame('GET', $peticion->method());

                $autorizacion = $peticion->header('Authorization');

                self::assertCount(1, $autorizacion);
                self::assertStringStartsWith('Bearer ', $autorizacion[0]);

                $jwt = $this->decodificar(substr($autorizacion[0], 7));

                self::assertSame('42', $jwt->sub);
                self::assertSame('GET', $jwt->method);
                self::assertSame($ruta, $jwt->target);

                return true;
            });
        }
    }
}