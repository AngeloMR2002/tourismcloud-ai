<?php

namespace Tests\Feature;

use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Establecimientos\Models\Establecimiento;
use App\Modules\Rutas\Models\Ruta;
use App\Modules\Valoraciones\Models\Valoracion;
use Database\Seeders\CatalogoSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\DB;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable: el seeder usa bloqueos consultivos de PostgreSQL. */
class CatalogoSeederPostgresTest extends TestCase
{
    private ?string $esquema = null;

    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static fn ($app) => $app->useEnvironmentPath(__DIR__.'/__sin_archivos_de_entorno__'));
        $app->instance('log', new NullLogger);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $config = getenv('CATALOGO_SEEDER_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define CATALOGO_SEEDER_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'catalogo_seeder_test_'.bin2hex(random_bytes(8));
        config()->set([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_replace(json_decode($config, true, 32, JSON_THROW_ON_ERROR), ['driver' => 'pgsql', 'search_path' => $this->esquema]),
        ]);
        DB::purge('pgsql');
        DB::statement('CREATE SCHEMA "'.$this->esquema.'"');
        DB::statement('SET search_path TO "'.$this->esquema.'"');

        $migraciones = glob(database_path('migrations/*.php'));
        sort($migraciones);
        foreach ($migraciones as $archivo) {
            (require $archivo)->up();
        }
    }

    protected function tearDown(): void
    {
        if ($this->esquema !== null && preg_match('/\Acatalogo_seeder_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
        }

        parent::tearDown();
    }

    public function test_usa_las_cuentas_demo_del_backend_si_las_variables_estan_vacias(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '']]);

        $this->seed(CatalogoSeeder::class);

        $this->assertSame(1, (int) Destino::where('nombre', 'Chimbote')->value('operador_id'));
    }

    public function test_carga_los_destinos_nacionales_inactivos_y_las_resenas_de_la_agencia_una_sola_vez(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '']]);

        $this->seed(CatalogoSeeder::class);
        $this->seed(CatalogoSeeder::class);

        $this->assertSame(['Chimbote'], Destino::where('organizacion_id', 1)->where('estado', 'activo')->pluck('nombre')->all());
        $this->assertSame(9, Destino::where('organizacion_id', 1)->where('estado', 'inactivo')->whereNull('operador_id')->count());
        $this->assertTrue(Destino::where('nombre', 'Tumbes')->exists());
        $agencia = Establecimiento::where('nombre', 'Antonella Tours')->sole();
        $this->assertSame('agencia', $agencia->tipo);
        $this->assertSame([101, 102, 103], Valoracion::where('valorable_type', 'establecimiento')->where('valorable_id', $agencia->id)
            ->orderBy('usuario_id')->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame(0, Atractivo::where('organizacion_id', 1)
            ->where(fn ($sinUbicar) => $sinUbicar->whereNull('latitud')->orWhereNull('longitud'))->count());
        $plaza = Atractivo::where('nombre', 'Plaza Mayor de Nuevo Chimbote')->sole();
        $this->assertSame(['-9.1220905', '-78.5311522'], [$plaza->latitud, $plaza->longitud]);
        $this->assertSame(0, Atractivo::where('estado', 'activo')
            ->whereNotIn('id', DB::table('horarios')->whereNotNull('atractivo_id')->select('atractivo_id'))->count());
    }

    public function test_en_local_carga_una_segunda_empresa_con_su_propio_catalogo(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '', 'operador_andes_id' => '']]);

        $this->seed(CatalogoSeeder::class);
        $this->seed(CatalogoSeeder::class);

        $caraz = Destino::where('nombre', 'Caraz')->sole();
        $this->assertSame([2, 7], [(int) $caraz->organizacion_id, (int) $caraz->operador_id]);
        $this->assertSame(['Laguna Parón', 'Plaza de Armas de Caraz'], Atractivo::where('organizacion_id', 2)->orderBy('nombre')->pluck('nombre')->all());
        $this->assertSame(['Caraz y Laguna Parón'], Ruta::where('organizacion_id', 2)->pluck('nombre')->all());
        $this->assertSame(0, Destino::where('organizacion_id', 2)->where('id', '!=', $caraz->id)->count());
        $this->assertSame(1, (int) Destino::where('nombre', 'Chimbote')->value('organizacion_id'));
    }

    public function test_no_pisa_las_coordenadas_corregidas_desde_el_panel(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '']]);
        $this->seed(CatalogoSeeder::class);
        Atractivo::where('nombre', 'Plaza Grau')->update(['latitud' => -9.0700000, 'longitud' => -78.5800000]);

        $this->seed(CatalogoSeeder::class);

        $plaza = Atractivo::where('nombre', 'Plaza Grau')->sole();
        $this->assertSame(['-9.0700000', '-78.5800000'], [$plaza->latitud, $plaza->longitud]);
    }

    public function test_exige_ids_explicitos_fuera_de_local_aunque_las_variables_esten_vacias(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '']]);
        $this->app['env'] = 'production';

        try {
            $this->app->call([$this->app->make(CatalogoSeeder::class), 'run']);
            $this->fail('Se esperaba que faltara el operador demo.');
        } catch (RuntimeException $error) {
            $this->assertSame('Configura CATALOGO_DEMO_OPERADOR_ID con un ID de prueba de backend.', $error->getMessage());
        }

        $this->assertSame(0, Destino::count());
    }
}
