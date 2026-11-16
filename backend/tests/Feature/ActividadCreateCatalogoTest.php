<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ActividadCreateCatalogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_obtiene_destinos_y_categorias_desde_catalogo(): void
    {
        $this->withoutVite();

        config([
            'catalogo.url' => 'http://127.0.0.1:8001',
            'catalogo.identidad.secreto' => str_repeat('a', 64),
        ]);

        $operador = Usuario::create(
            UserFactory::new()->raw([
                'rol' => 'operador_turistico',
                'estado' => 'activo',
            ])
        );

        Http::preventStrayRequests();

        Http::fake([
            '127.0.0.1:8001/api/operador/actividades/destinos' =>
                Http::response([
                    'data' => [
                        [
                            'id' => '901',
                            'nombre' => 'Destino remoto activo',
                            'estado' => 'activo',
                        ],
                        [
                            'id' => '902',
                            'nombre' => 'Destino remoto inactivo',
                            'estado' => 'inactivo',
                        ],
                    ],
                ], 200),

            '127.0.0.1:8001/api/operador/actividades/categorias' =>
                Http::response([
                    'data' => [
                        [
                            'id' => '801',
                            'nombre' => 'Categoria remota de prueba',
                        ],
                    ],
                ], 200),
        ]);

        $respuesta = $this->actingAs($operador)
            ->get(route('operador.actividades.create'));

        $respuesta
            ->assertOk()
            ->assertSee('Destino remoto activo')
            ->assertDontSee('Destino remoto inactivo')
            ->assertSee('Categoria remota de prueba');

        Http::assertSentCount(2);

        Http::assertSent(
            fn ($request) =>
                $request->method() === 'GET'
                && $request->url() ===
                    'http://127.0.0.1:8001/api/operador/actividades/destinos'
                && str_starts_with(
                    $request->header('Authorization')[0] ?? '',
                    'Bearer '
                )
        );

        Http::assertSent(
            fn ($request) =>
                $request->method() === 'GET'
                && $request->url() ===
                    'http://127.0.0.1:8001/api/operador/actividades/categorias'
                && str_starts_with(
                    $request->header('Authorization')[0] ?? '',
                    'Bearer '
                )
        );
    }
}
