<?php

namespace Tests\Feature;

use App\Modules\Destinos\Models\Destino;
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
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '', 'turista_id' => '']]);

        $this->seed(CatalogoSeeder::class);

        $this->assertSame(1, (int) Destino::where('nombre', 'Demo · Cusco')->value('operador_id'));
    }

    public function test_exige_ids_explicitos_fuera_de_local_aunque_las_variables_esten_vacias(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '', 'turista_id' => '']]);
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
