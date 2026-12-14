<?php

namespace Tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\DB;
use Psr\Log\NullLogger;
use Tests\TestCase;

/** Migración de datos por empresa sobre PostgreSQL real, en un esquema desechable. */
class OrganizacionCatalogoMigracionPostgresTest extends TestCase
{
    private const string MIGRACION = '2026_12_14_174222_add_organizacion_to_catalogo.php';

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
        $this->esquema = 'catalogo_org_test_'.bin2hex(random_bytes(8));
        config()->set([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_replace(json_decode($config, true, 32, JSON_THROW_ON_ERROR), ['driver' => 'pgsql', 'search_path' => $this->esquema]),
            'app.empresa_organizacion_id' => 4,
        ]);
        DB::purge('pgsql');
        DB::statement('CREATE SCHEMA "'.$this->esquema.'"');
        DB::statement('SET search_path TO "'.$this->esquema.'"');

        $migraciones = glob(database_path('migrations/*.php'));
        sort($migraciones);
        foreach ($migraciones as $archivo) {
            if (basename($archivo) !== self::MIGRACION) {
                (require $archivo)->up();
            }
        }

        DB::table('destinos')->insert([
            ['id' => 1, 'organizacion_id' => null, 'nombre' => 'Chimbote', 'pais' => 'Perú'],
            ['id' => 2, 'organizacion_id' => 9, 'nombre' => 'Huaraz', 'pais' => 'Perú'],
        ]);
        foreach ([1 => 'Malecón', 2 => 'Laguna'] as $destino => $nombre) {
            DB::table('atractivos')->insert(['id' => $destino, 'destino_id' => $destino, 'nombre' => $nombre]);
            DB::table('actividades')->insert(['id' => $destino, 'destino_id' => $destino, 'nombre' => 'Tour '.$nombre]);
            DB::table('establecimientos')->insert(['id' => $destino, 'destino_id' => $destino, 'tipo' => 'hotel', 'nombre' => 'Hotel '.$nombre]);
            DB::table('rutas')->insert(['id' => $destino, 'destino_id' => $destino, 'nombre' => 'Ruta '.$nombre]);
            DB::table('ruta_paradas')->insert(['ruta_id' => $destino, 'atractivo_id' => $destino, 'orden' => 1]);
        }
        foreach (['destinos', 'atractivos', 'actividades', 'establecimientos', 'rutas'] as $tabla) {
            DB::statement("SELECT setval(pg_get_serial_sequence('{$tabla}', 'id'), 10)");
        }

        (require database_path('migrations/'.self::MIGRACION))->up();
    }

    protected function tearDown(): void
    {
        if ($this->esquema !== null && preg_match('/\Acatalogo_org_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
        }

        parent::tearDown();
    }

    public function test_asigna_la_empresa_inicial_y_los_hijos_heredan_la_de_su_destino(): void
    {
        $this->assertSame([1 => 4, 2 => 9], DB::table('destinos')->orderBy('id')->pluck('organizacion_id', 'id')->all());

        foreach (['atractivos', 'actividades', 'establecimientos', 'rutas'] as $tabla) {
            $this->assertSame([1 => 4, 2 => 9], DB::table($tabla)->orderBy('id')->pluck('organizacion_id', 'id')->all(), $tabla);
        }
    }

    public function test_la_empresa_es_obligatoria(): void
    {
        $this->assertRechazo('23502', fn () => DB::table('destinos')->insert(['nombre' => 'Sin empresa', 'pais' => 'Perú']));
        $this->assertRechazo('23502', fn () => DB::table('atractivos')->insert(['destino_id' => 1, 'nombre' => 'Sin empresa']));
    }

    public function test_un_hijo_no_puede_apuntar_al_destino_de_otra_empresa(): void
    {
        foreach (['atractivos' => [], 'actividades' => [], 'establecimientos' => ['tipo' => 'hotel'], 'rutas' => []] as $tabla => $extra) {
            $this->assertRechazo('23503', fn () => DB::table($tabla)->insert(
                ['destino_id' => 2, 'organizacion_id' => 4, 'nombre' => 'Cruzado', ...$extra]
            ));
        }
        $this->assertRechazo('23503', fn () => DB::table('rutas')->where('id', 1)->update(['destino_id' => 2]));
    }

    public function test_una_ruta_solo_admite_paradas_de_su_empresa(): void
    {
        $this->assertRechazo('23514', fn () => DB::table('ruta_paradas')->insert(['ruta_id' => 1, 'atractivo_id' => 2, 'orden' => 2]));
        $this->assertRechazo('23514', fn () => DB::table('ruta_paradas')->where('ruta_id', 1)->update(['atractivo_id' => 2]));

        DB::table('atractivos')->insert(['id' => 3, 'destino_id' => 1, 'organizacion_id' => 4, 'nombre' => 'Plaza']);
        DB::table('ruta_paradas')->insert(['ruta_id' => 1, 'atractivo_id' => 3, 'orden' => 2]);
        $this->assertSame(2, DB::table('ruta_paradas')->where('ruta_id', 1)->count());
    }

    public function test_al_eliminar_un_destino_se_eliminan_sus_hijos(): void
    {
        DB::table('destinos')->where('id', 2)->delete();

        foreach (['atractivos', 'actividades', 'establecimientos', 'rutas'] as $tabla) {
            $this->assertSame([1], DB::table($tabla)->pluck('id')->all(), $tabla);
        }
    }

    public function test_la_migracion_es_reversible(): void
    {
        (require database_path('migrations/'.self::MIGRACION))->down();

        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('rutas', 'organizacion_id'));
        DB::table('destinos')->insert(['id' => 3, 'nombre' => 'Sin empresa', 'pais' => 'Perú']);
        DB::table('ruta_paradas')->insert(['ruta_id' => 1, 'atractivo_id' => 2, 'orden' => 2]);
        $this->assertSame(3, DB::table('destinos')->count());
    }

    private function assertRechazo(string $codigo, callable $operacion): void
    {
        DB::beginTransaction();
        try {
            $operacion();
            $this->fail('Se esperaba el rechazo '.$codigo.'.');
        } catch (QueryException $error) {
            $this->assertSame($codigo, $error->getCode());
        } finally {
            DB::rollBack();
        }
    }
}
