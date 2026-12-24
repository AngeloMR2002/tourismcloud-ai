<?php

namespace Tests\Feature;

use App\Modules\Actividades\Models\Actividad;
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

    public function test_carga_precios_y_horarios_por_dia(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '', 'operador_andes_id' => '']]);

        $this->seed(CatalogoSeeder::class);

        $this->assertSame(['Caleta Colorada diferenciado' => '50.00', 'Cerro de la Juventud y experiencia gastronómica' => '60.00',
            'City Tour Chimbote y Nuevo Chimbote' => '35.00', 'Tour Isla Blanca' => '80.00'],
            Actividad::orderBy('nombre')->pluck('costo', 'nombre')->all());
        $this->assertSame('30.00', Atractivo::where('nombre', 'Laguna Parón')->value('costo_entrada'));
        $this->assertSame(0, Atractivo::where('organizacion_id', 1)->where('costo_entrada', '>', 0)->count());
        $this->assertSame(['Antonella Tours' => 'Medio', 'Hotel Remanso' => 'Medio', 'Salón de la Causa' => 'Bajo'],
            Establecimiento::orderBy('nombre')->pluck('rango_precio', 'nombre')->all());

        $this->assertSame(['sabado' => '07:00-12:00', 'domingo' => '07:00-12:00'], $this->horario('actividad_id', Actividad::where('nombre', 'Tour Isla Blanca')->value('id')));
        $catedral = $this->horario('atractivo_id', Atractivo::where('nombre', 'Catedral de Nuevo Chimbote')->value('id'));
        $this->assertSame(['07:00-19:00', '07:00-13:00'], [$catedral['sabado'], $catedral['domingo']]);
        $agencia = $this->horario('establecimiento_id', Establecimiento::where('nombre', 'Antonella Tours')->value('id'));
        $this->assertSame(['09:00-19:00', '09:00-13:00', null], [$agencia['viernes'], $agencia['sabado'], $agencia['domingo'] ?? null]);
        $this->assertArrayNotHasKey('lunes', $this->horario('establecimiento_id', Establecimiento::where('nombre', 'Salón de la Causa')->value('id')));
    }

    public function test_actualiza_una_base_con_la_carga_inicial_sin_pisar_lo_cambiado_en_el_panel(): void
    {
        config(['catalogo_demo' => ['operador_id' => '', 'proveedor_id' => '']]);
        $this->seed(CatalogoSeeder::class);
        // Estado de una base sembrada con la primera versión: precios en 0, rango «Medio» y el mismo horario toda la semana.
        $isla = Actividad::where('nombre', 'Tour Isla Blanca')->value('id');
        $plazaGrau = Atractivo::where('nombre', 'Plaza Grau')->value('id');
        Actividad::query()->update(['costo' => 0]);
        Establecimiento::where('nombre', 'Salón de la Causa')->update(['rango_precio' => 'Medio']);
        $this->reemplazarHorario('actividad_id', $isla, '07:00', '15:00');
        $this->reemplazarHorario('atractivo_id', $plazaGrau, '07:00', '20:00');
        // Cambios hechos después desde el panel: se conservan.
        Actividad::where('nombre', 'City Tour Chimbote y Nuevo Chimbote')->update(['costo' => 40]);
        $this->reemplazarHorario('atractivo_id', Atractivo::where('nombre', 'Malecón de Chimbote')->value('id'), '08:00', '21:00');

        $this->seed(CatalogoSeeder::class);

        $this->assertSame(['80.00', '40.00'], [Actividad::find($isla)->costo, Actividad::where('nombre', 'City Tour Chimbote y Nuevo Chimbote')->value('costo')]);
        $this->assertSame('Bajo', Establecimiento::where('nombre', 'Salón de la Causa')->value('rango_precio'));
        $this->assertSame(['sabado' => '07:00-12:00', 'domingo' => '07:00-12:00'], $this->horario('actividad_id', $isla));
        $this->assertSame(array_fill_keys(['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'], '06:00-22:00'), $this->horario('atractivo_id', $plazaGrau));
        $this->assertSame('08:00-21:00', $this->horario('atractivo_id', Atractivo::where('nombre', 'Malecón de Chimbote')->value('id'))['lunes']);
    }

    /** @return array<string, string> día => «HH:mm-HH:mm», en el orden de la semana */
    private function horario(string $columna, int $id): array
    {
        $dias = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];
        $filas = DB::table('horarios')->where($columna, $id)->get()
            ->mapWithKeys(fn (object $fila): array => [$fila->dia => substr($fila->hora_inicio, 0, 5).'-'.substr($fila->hora_fin, 0, 5)]);

        return array_filter(array_combine($dias, array_map(fn (string $dia): ?string => $filas->get($dia), $dias)));
    }

    private function reemplazarHorario(string $columna, int $id, string $abre, string $cierra): void
    {
        DB::table('horarios')->where($columna, $id)->delete();
        foreach (['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'] as $dia) {
            DB::table('horarios')->insert([$columna => $id, 'dia' => $dia, 'hora_inicio' => $abre, 'hora_fin' => $cierra]);
        }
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
