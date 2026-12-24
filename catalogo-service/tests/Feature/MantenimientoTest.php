<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MantenimientoTest extends TestCase
{
    private const array TABLAS = ['cache', 'cache_locks', 'identidad_afirmaciones_cache'];

    private ?string $esquema = null;

    protected function setUp(): void
    {
        parent::setUp();
        $conexion = getenv('MANTENIMIENTO_TEST_DB');
        if (! is_string($conexion) || $conexion === '') {
            $this->markTestSkipped('Define MANTENIMIENTO_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $esquema = 'mantenimiento_test_'.bin2hex(random_bytes(8));

        config([
            'database.connections.mantenimiento' => array_replace(
                json_decode($conexion, true, 32, JSON_THROW_ON_ERROR),
                ['driver' => 'pgsql', 'search_path' => $esquema, 'charset' => 'utf8', 'prefix' => ''],
            ),
            'cache.stores.database.connection' => 'mantenimiento',
            'cache.stores.database.lock_connection' => null,
            'cache.stores.database.lock_table' => null,
            'cache.stores.afirmaciones.connection' => 'mantenimiento',
        ]);
        DB::connection('mantenimiento')->statement('CREATE SCHEMA "'.$esquema.'"');
        $this->esquema = $esquema;
        foreach (self::TABLAS as $tabla) {
            Schema::connection('mantenimiento')->create($tabla, function (Blueprint $table) use ($tabla): void {
                $table->string('key')->primary();
                $table->string($tabla === 'cache_locks' ? 'owner' : 'value');
                $table->bigInteger('expiration');
            });
        }
    }

    protected function tearDown(): void
    {
        if ($this->esquema !== null) {
            DB::connection('mantenimiento')->statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('mantenimiento');
        }

        parent::tearDown();
    }

    public function test_borra_solo_las_entradas_caducadas_de_cada_tabla(): void
    {
        foreach (self::TABLAS as $tabla) {
            $this->insertar($tabla, 'caducada', now()->subSecond()->getTimestamp());
            $this->insertar($tabla, 'justo-ahora', now()->getTimestamp());
            $this->insertar($tabla, 'vigente', now()->addMinute()->getTimestamp());
        }

        $this->artisan('cache:limpiar-caducada')
            ->expectsOutput('cache: 2 filas caducadas eliminadas')
            ->expectsOutput('cache_locks: 2 filas caducadas eliminadas')
            ->expectsOutput('identidad_afirmaciones_cache: 2 filas caducadas eliminadas')
            ->assertSuccessful();

        foreach (self::TABLAS as $tabla) {
            self::assertSame(['vigente'], DB::connection('mantenimiento')->table($tabla)->pluck('key')->all(), $tabla);
        }
    }

    public function test_borra_por_lotes_cuando_hay_muchas_caducadas(): void
    {
        $caducidad = now()->subHour()->getTimestamp();
        DB::connection('mantenimiento')->table('cache')->insert(array_map(
            fn (int $i) => ['key' => "clave-{$i}", 'value' => 'x', 'expiration' => $caducidad],
            range(1, 2500),
        ));

        $this->artisan('cache:limpiar-caducada')->expectsOutput('cache: 2500 filas caducadas eliminadas')->assertSuccessful();
        self::assertSame(0, DB::connection('mantenimiento')->table('cache')->count());
    }

    public function test_repetirla_no_tiene_efectos(): void
    {
        $this->insertar('cache', 'vigente', now()->addMinute()->getTimestamp());

        $this->artisan('cache:limpiar-caducada')->expectsOutput('cache: 0 filas caducadas eliminadas')->assertSuccessful();
        $this->artisan('cache:limpiar-caducada')->expectsOutput('cache: 0 filas caducadas eliminadas')->assertSuccessful();
        self::assertSame(1, DB::connection('mantenimiento')->table('cache')->count());
    }

    public function test_un_paso_fallido_no_impide_los_demas_y_la_orden_informa_el_fallo(): void
    {
        // Sin las tablas de cargas, las tres limpiezas de cargas fallan; la de caché debe ejecutarse igual.
        $this->insertar('cache', 'caducada', now()->subMinute()->getTimestamp());

        $this->artisan('mantenimiento:ejecutar')->assertFailed();
        self::assertSame(0, DB::connection('mantenimiento')->table('cache')->count());
    }

    public function test_se_programa_cada_hora_en_una_sola_instancia(): void
    {
        $eventos = collect(app(Schedule::class)->events())
            ->filter(fn (Event $evento) => str_contains((string) $evento->command, 'mantenimiento:ejecutar'));

        self::assertCount(1, $eventos);
        $evento = $eventos->first();
        self::assertSame('0 * * * *', $evento->expression);
        self::assertTrue($evento->withoutOverlapping);
        self::assertTrue($evento->onOneServer);
        self::assertCount(1, app(Schedule::class)->events(), 'Todo el mantenimiento se programa como una sola orden.');
    }

    private function insertar(string $tabla, string $clave, int $expiracion): void
    {
        DB::connection('mantenimiento')->table($tabla)->insert([
            'key' => $clave, $tabla === 'cache_locks' ? 'owner' : 'value' => 'x', 'expiration' => $expiracion,
        ]);
    }
}
