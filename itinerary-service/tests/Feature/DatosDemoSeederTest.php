<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ItinerarySeeder;
use Illuminate\Database\Seeder;
use Tests\TestCase;

/** Fuera de local, los itinerarios de demostración solo se cargan si se piden con DATOS_DEMO. */
class DatosDemoSeederTest extends TestCase
{
    public function test_en_produccion_solo_carga_los_itinerarios_demo_con_datos_demo(): void
    {
        $doble = new class extends Seeder
        {
            public int $ejecuciones = 0;

            public function run(): void
            {
                $this->ejecuciones++;
            }
        };
        $this->app->instance(ItinerarySeeder::class, $doble);
        $this->app['env'] = 'production';

        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
        $this->assertSame(0, $doble->ejecuciones);

        config(['app.datos_demo' => true]);
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
        $this->assertSame(1, $doble->ejecuciones);
    }
}
