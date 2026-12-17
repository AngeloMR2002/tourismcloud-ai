<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment(['local', 'testing']) || config('app.datos_demo')) {
            $this->call(ItinerarySeeder::class);
        }
    }
}
