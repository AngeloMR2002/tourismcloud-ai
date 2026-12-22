<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use App\Modules\Valoraciones\Services\ClienteCatalogoValoraciones;
use App\Modules\Valoraciones\Services\FirmadorValoracionesCatalogo;
use App\Modules\Valoraciones\Services\LecturaValoracionesCatalogo;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Fluent;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\TestCase;

/** HTTP y vistas reales; catálogo simulado y SQL limitado a consultas de Usuarios. */
#[AllowMockObjectsWithoutExpectations]
class ValoracionesCatalogoTest extends TestCase
{
    private string $secreto;

    private array $consultas = [];

    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static function ($app): void {
            $app->useEnvironmentPath(__DIR__.'/__sin_archivos_de_entorno__');
        });
        $app->afterResolving('db', static function ($db): void {
            foreach (['pgsql', 'sqlite', 'mysql', 'mariadb', 'sqlsrv'] as $driver) {
                $db->extend($driver, static fn () => throw new LogicException('Conexión real prohibida en esta suite.'));
            }
        });
        $app->instance('log', new NullLogger);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarPortalDePrueba();
        $this->withoutVite();
        $this->secreto = bin2hex(random_bytes(48));
        config()->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
            'app.debug' => false,
            'catalogo.url' => 'https://catalogo.test',
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => str_repeat('i', 32),
            'catalogo.identidad.secreto' => $this->secreto,
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'solo_simulacion'],
            'session.driver' => 'array',
        ]);
        $conexion = $this->getMockBuilder(PostgresConnection::class)
            ->setConstructorArgs([static fn () => throw new LogicException('PDO prohibido en esta suite.')])
            ->onlyMethods(['select'])->getMock();
        $conexion->method('select')->willReturnCallback(function ($sql, $bindings = []): array {
            self::assertDoesNotMatchRegularExpression('/from "(?:valoraciones|rutas|ruta_paradas|atractivos|destinos|categorias_interes|imagenes|horarios|itinerarios)"/', $sql);
            $this->consultas[] = [$sql, $bindings];
            if (str_contains($sql, 'from "favoritos"')) {
                return [];
            }

            self::assertStringContainsString('from "usuarios"', $sql);

            return [(object) ['id' => 42, 'nombre' => 'Ana', 'apellido' => 'Turista']];
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);
        Http::preventStrayRequests();
    }

    private function usuario(string $rol = 'turista'): Usuario
    {
        $usuario = new Usuario;
        $usuario->setRawAttributes(['id' => 42, 'nombre' => 'Ana', 'apellido' => 'Operadora', 'rol' => $rol, 'estado' => 'activo']);
        $usuario->exists = true;

        return $usuario;
    }

    private function valoracion(): array
    {
        return ['id' => '51', 'usuario_id' => '42', 'valorable_id' => '31', 'valorable_type' => 'atractivo', 'puntuacion' => 5,
            'comentario' => 'Excelente', 'visita_verificada' => false, 'created_at' => '2026-11-18T12:00:00Z', 'updated_at' => '2026-11-18T12:00:00Z'];
    }

    private function resumen(): array
    {
        $distribucion = [];
        foreach ([5, 4, 3, 2, 1] as $estrella) {
            $distribucion[$estrella] = ['estrella' => $estrella, 'cantidad' => $estrella === 5 ? 1 : 0, 'porcentaje' => $estrella === 5 ? 100 : 0];
        }

        return ['valorable_type' => 'atractivo', 'valorable_id' => '31', 'total_resenas' => 1, 'promedio_puntuacion' => 5, 'distribucion_estrellas' => $distribucion];
    }

    private function datos(): array
    {
        return ['valorable_type' => 'atractivo', 'valorable_id' => '31', 'puntuacion' => '5', 'comentario' => 'Excelente'];
    }

    public function test_creacion_y_actualizacion_usan_put_firmado_sin_tablas_locales(): void
    {
        $intento = 0;
        Http::fake(['https://catalogo.test/api/usuario/valoraciones/atractivo/31' => function () use (&$intento) {
            return Http::response(['data' => $this->valoracion()], ++$intento === 1 ? 201 : 200);
        }]);
        foreach ([201 => 'created', 200 => 'updated'] as $codigo => $mensaje) {

            $this->actingAs($this->usuario())->from('/e/antonella-tours/catalogo/atractivos/31')->post('/valoraciones', $this->datos() + ['usuario_id' => '99', 'visita_verificada' => true, 'accion' => 'valoraciones.eliminar_terceros'])
                ->assertRedirect('/e/antonella-tours/catalogo/atractivos/31')->assertSessionHas('exito', __('reviews.'.$mensaje));
            Http::assertSent(function ($request): bool {
                self::assertSame('PUT', $request->method());
                self::assertSame(['puntuacion' => 5, 'comentario' => 'Excelente'], json_decode($request->body(), true));
                $claims = JWT::decode(substr($request->header('Authorization')[0], 7), new Key($this->secreto, 'HS256'));
                self::assertSame('42', $claims->sub);
                self::assertSame(hash('sha256', $request->body()), $claims->body_sha256);
                self::assertSame('/api/usuario/valoraciones/atractivo/31', $claims->target);
                self::assertFalse(isset($claims->accion));

                return true;
            });
        }
        self::assertSame([], $this->consultas);
    }

    public function test_eliminacion_propia_y_moderacion_siguen_rutas_y_permisos_distintos(): void
    {
        Http::fake([
            'https://catalogo.test/api/usuario/valoraciones/51' => Http::response('', 204),
            'https://catalogo.test/api/moderacion/valoraciones/51' => Http::response('', 204),
        ]);
        $this->actingAs($this->usuario())->delete('/valoraciones/51')->assertRedirect()->assertSessionHas('exito');
        $this->actingAs($this->usuario('administrador'))->delete('/valoraciones/51')->assertRedirect()->assertSessionHas('exito');
        foreach (Http::recorded() as [$request]) {
            $claims = JWT::decode(substr($request->header('Authorization')[0], 7), new Key($this->secreto, 'HS256'));
            self::assertSame('DELETE', $claims->method);
            self::assertSame(hash('sha256', $request->body()), $claims->body_sha256);
            if (str_contains($request->url(), '/moderacion/')) {
                self::assertSame('administrador', $claims->rol);
                self::assertSame('valoraciones.eliminar_terceros', $claims->accion);
            } else {
                self::assertFalse(isset($claims->accion));
            }
        }
        self::assertSame([], $this->consultas);
        Http::assertSentCount(2);
    }

    public function test_firmador_rechaza_moderacion_para_no_administrador(): void
    {
        $request = Request::create('/');
        $request->setUserResolver(fn () => $this->usuario());
        $this->expectException(AuthorizationException::class);
        app(FirmadorValoracionesCatalogo::class)->firmar($request, 'DELETE', '/api/moderacion/valoraciones/51', 'application/json', '');
    }

    public function test_detalle_remoto_resuelve_autores_y_valoracion_propia_sin_leer_resenas_locales(): void
    {
        Http::fake(['https://catalogo.test/api/catalogo/valoraciones/atractivo/31' => Http::response(['data' => $this->resumen() + ['valoraciones' => [$this->valoracion()]]])]);
        $modelo = new Fluent(['id' => '31']);
        app(LecturaValoracionesCatalogo::class)->detalle($modelo, 'atractivo', 42);
        self::assertSame('Ana', $modelo->valoraciones[0]->usuario->nombre);
        self::assertSame(42, $modelo->mi_valoracion->usuario_id);
        self::assertSame(1, $modelo->total_resenas);
        self::assertSame(5.0, $modelo->promedio_puntuacion);
        self::assertInstanceOf(Carbon::class, $modelo->valoraciones[0]->created_at);
        self::assertCount(1, $this->consultas);
        Http::assertNotSent(fn ($request) => $request->hasHeader('Authorization'));
    }

    public function test_resumenes_agrupados_no_consultan_sql_y_usan_lotes_de_cien(): void
    {
        Http::fake(fn () => Http::response(['data' => []]));
        $modelos = collect(range(1, 101))->map(fn ($id) => new Fluent(['id' => (string) $id]));
        app(LecturaValoracionesCatalogo::class)->resumir($modelos, 'atractivo');
        Http::assertSentCount(2);
        self::assertSame(0, $modelos[0]->total_resenas);
        self::assertSame([], $this->consultas);
    }

    public function test_errores_422_conservan_formulario_sin_exponer_textos_remotos(): void
    {
        Http::fake(['https://catalogo.test/api/usuario/valoraciones/atractivo/31' => Http::response(['errors' => ['comentario' => ['Privado']]], 422)]);
        $this->actingAs($this->usuario())->from('/e/antonella-tours/catalogo/atractivos/31')->post('/valoraciones', $this->datos())
            ->assertRedirect('/e/antonella-tours/catalogo/atractivos/31')->assertSessionHasErrors('comentario')->assertSessionHasInput('comentario', 'Excelente');
        Http::assertSentCount(1);
    }

    public function test_timeout_no_reintenta_y_conserva_entrada(): void
    {
        $intentos = 0;
        Http::fake(['https://catalogo.test/api/usuario/valoraciones/atractivo/31' => static function () use (&$intentos): never {
            $intentos++;
            throw new ConnectionException('Privado');
        }]);
        $this->actingAs($this->usuario())->from('/e/antonella-tours/catalogo/atractivos/31')->post('/valoraciones', $this->datos())
            ->assertRedirect('/e/antonella-tours/catalogo/atractivos/31')->assertSessionHasErrors('catalogo')->assertSessionHasInput('comentario', 'Excelente');
        self::assertSame(1, $intentos);
    }

    public function test_recurso_inexistente_muestra_mensaje_y_valoracion_ajena_se_rechaza(): void
    {
        Http::fake([
            'https://catalogo.test/api/usuario/valoraciones/atractivo/31' => Http::response([], 404),
            'https://catalogo.test/api/usuario/valoraciones/51' => Http::response([], 403),
        ]);
        $this->actingAs($this->usuario())->post('/valoraciones', $this->datos())->assertSessionHas('error', __('reviews.target_missing'));
        $this->delete('/valoraciones/51')->assertForbidden();
        self::assertSame([], $this->consultas);
    }

    public function test_invitado_y_usuario_inactivo_no_contactan_api(): void
    {
        Http::fake();
        $this->post('/valoraciones', $this->datos())->assertRedirect();
        $this->delete('/valoraciones/51')->assertRedirect();
        $user = $this->usuario();
        $user->estado = 'inactivo';
        $this->actingAs($user)->from('/e/antonella-tours/catalogo/atractivos/31')->post('/valoraciones', $this->datos())
            ->assertRedirect('/e/antonella-tours/catalogo/atractivos/31')
            ->assertSessionHas('error', __('reviews.account_inactive'))->assertSessionHasInput('comentario', 'Excelente');
        $this->actingAs($user)->from('/e/antonella-tours/catalogo/atractivos/31')->delete('/valoraciones/51')
            ->assertRedirect('/e/antonella-tours/catalogo/atractivos/31')->assertSessionHas('error', __('reviews.account_inactive'));
        Http::assertNothingSent();
    }

    public function test_validacion_local_rechaza_puntuacion_tipo_y_id_invalidos(): void
    {
        Http::fake();
        $this->actingAs($this->usuario())->post('/valoraciones', array_replace($this->datos(), ['puntuacion' => 6, 'valorable_type' => 'ruta', 'valorable_id' => '9223372036854775808']))
            ->assertSessionHasErrors(['puntuacion', 'valorable_type', 'valorable_id']);
        Http::assertNothingSent();
    }

    public function test_valoracion_propia_nula_y_respuestas_invalidas_se_controlan(): void
    {
        Http::fake(['https://catalogo.test/api/usuario/valoraciones/atractivo/31/mia' => Http::response(['data' => null])]);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $this->usuario());
        self::assertNull(app(ClienteCatalogoValoraciones::class)->propia($request, 'atractivo', '31'));
        Http::fake(['https://catalogo.test/api/usuario/valoraciones/atractivo/31' => Http::response(['data' => ['id' => '51']], 201)]);
        $this->actingAs($this->usuario())->post('/valoraciones', $this->datos())->assertSessionHasErrors('catalogo');
    }

    #[DataProvider('paginasConResenas')]
    public function test_paginas_renderizan_resenas_remotas_con_autor_y_acciones_propias(string $tipo, string $plural): void
    {
        $resumen = array_replace($this->resumen(), ['valorable_type' => $tipo]);
        $valoracion = array_replace($this->valoracion(), ['valorable_type' => $tipo]);
        $recurso = ['id' => '31', 'destino_id' => '91', 'nombre' => 'Lugar remoto', 'descripcion' => 'Descripcion', 'estado' => 'activo',
            'destino' => ['id' => '91', 'nombre' => 'Destino remoto'], 'categorias' => [], 'imagenes' => [], 'horarios' => [],
            'costo_entrada' => '12.30', 'tipo' => 'hotel', 'direccion' => 'Calle 123', 'rango_precio' => 'Medio'];
        Http::fake([
            'https://itinerary.test/api/turista/itinerarios/opciones?destino_id=91' => ['data' => []],
            'https://catalogo.test/api/catalogo/'.$plural.'/31?organizacion_id=1' => Http::response(['data' => $recurso]),
            'https://catalogo.test/api/catalogo/valoraciones/'.$tipo.'/31?organizacion_id=1' => Http::response(['data' => $resumen + ['valoraciones' => [$valoracion]]]),
        ]);
        $this->actingAs($this->usuario())->get('/e/antonella-tours/catalogo/'.$plural.'/31')->assertOk()->assertSee('Excelente')
            ->assertSee('Ana Turista')->assertSee('/valoraciones/51', false)->assertSee(__('reviews.edit_my_review'));
        self::assertCount(2, $this->consultas);
        Http::assertSentCount(3);
    }

    public function test_una_cuenta_desactivada_ve_la_pagina_del_lugar_sin_consultar_sus_itinerarios(): void
    {
        $recurso = ['id' => '31', 'destino_id' => '91', 'nombre' => 'Lugar remoto', 'descripcion' => 'Descripcion', 'estado' => 'activo',
            'destino' => ['id' => '91', 'nombre' => 'Destino remoto'], 'categorias' => [], 'imagenes' => [], 'horarios' => [],
            'costo_entrada' => '12.30'];
        Http::fake([
            'https://catalogo.test/api/catalogo/atractivos/31?organizacion_id=1' => Http::response(['data' => $recurso]),
            'https://catalogo.test/api/catalogo/valoraciones/atractivo/31?organizacion_id=1' => Http::response(['data' => $this->resumen() + ['valoraciones' => [$this->valoracion()]]]),
        ]);
        $usuario = $this->usuario();
        $usuario->estado = 'inactivo';

        // Es la página a la que vuelve el aviso de cuenta desactivada: debe mostrarse, no responder 403.
        $this->actingAs($usuario)->get('/e/antonella-tours/catalogo/atractivos/31')->assertOk()->assertSee('Lugar remoto');
        Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), 'https://itinerary.test/'));
    }

    public static function paginasConResenas(): iterable
    {
        yield ['atractivo', 'atractivos'];
        yield ['establecimiento', 'establecimientos'];
    }
}
