<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(EmpresaSeeder::class);

        if (app()->environment(['local', 'testing']) || config('app.datos_demo')) {
            $this->call(BackendSeeder::class);
        }
    }
}
