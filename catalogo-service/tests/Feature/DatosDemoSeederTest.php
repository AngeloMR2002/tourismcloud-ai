<?php

namespace Tests\Feature;

use Database\Seeders\CatalogoSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Tests\TestCase;

/** Fuera de local, el catálogo de demostración solo se carga si se pide con DATOS_DEMO. */
class DatosDemoSeederTest extends TestCase
{
    /** Sin leer el .env del equipo: sus variables quedarían en el proceso y alterarían otras pruebas. */
    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static fn ($app) => $app->useEnvironmentPath(__DIR__.'/__sin_archivos_de_entorno__'));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_en_produccion_solo_carga_el_catalogo_demo_con_datos_demo(): void
    {
        $doble = new class extends Seeder
        {
            public int $ejecuciones = 0;

            public function run(): void
            {
                $this->ejecuciones++;
            }
        };
        $this->app->instance(CatalogoSeeder::class, $doble);
        $this->app['env'] = 'production';

        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
        $this->assertSame(0, $doble->ejecuciones);

        config(['app.datos_demo' => true]);
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
        $this->assertSame(1, $doble->ejecuciones);
    }
}
