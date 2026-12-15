<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmpresaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeedersEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    public function test_carga_la_empresa_y_las_cuentas_demo_sin_duplicar_en_una_segunda_ejecucion(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame('Antonella Tours', DB::table('organizaciones')->where('id', EmpresaSeeder::ORGANIZACION_ID)->value('nombre'));
        $this->assertSame(2, DB::table('organizaciones')->count());
        $this->assertSame(12, DB::table('usuarios')->count());
        $this->assertSame(2, (int) DB::table('usuarios')->where('email', 'elena.proveedor@tourismcloud.test')->value('organizacion_id'));
        $this->assertNull(DB::table('usuarios')->where('email', 'plataforma@tourismcloud.test')->value('organizacion_id'));
        $this->assertSame(EmpresaSeeder::ORGANIZACION_ID, (int) DB::table('usuarios')->where('email', 'operador@tourismcloud.test')->value('organizacion_id'));
        // La secuencia queda después del mayor id fijo (103); no se revierte entre pruebas, así que puede ir más allá.
        $this->assertGreaterThan(103, (int) DB::table('usuarios')->insertGetId([
            'nombre' => 'Nueva', 'apellido' => 'Cuenta', 'email' => 'nueva@tourismcloud.test', 'rol' => 'turista', 'estado' => 'activo',
        ]));
    }

    public function test_las_cuentas_de_las_resenas_no_pueden_iniciar_sesion(): void
    {
        $this->seed(EmpresaSeeder::class);

        $this->assertSame(3, DB::table('usuarios')->whereBetween('id', [101, 103])
            ->where('estado', 'inactivo')->whereNull('password')->count());
        $this->post('/login', ['email' => 'resena-101@antonellatours.invalid', 'password' => ''])->assertSessionHasErrors();
        $this->assertGuest();
    }
}
