<?php

namespace Tests\Feature;

use App\Services\DirectorioEmpresas;
use Database\Seeders\BackendSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EmpresaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

    protected function setUp(): void
    {
        parent::setUp();
        // Disco simulado: el seeder nunca escribe en storage/ del equipo durante las pruebas.
        Storage::fake(config('app.empresas_disco'));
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

    public function test_guarda_el_logo_de_la_empresa_una_sola_vez_y_el_portal_lo_sirve(): void
    {
        $this->seed(EmpresaSeeder::class);
        $ruta = DB::table('organizaciones')->where('id', EmpresaSeeder::ORGANIZACION_ID)->value('logo_ruta');

        $this->assertMatchesRegularExpression('#\Aempresas/1/logo-[0-9a-f]{24}\.png\z#', $ruta);
        Storage::disk(config('app.empresas_disco'))->assertExists($ruta);
        $this->assertSame(file_get_contents(EmpresaSeeder::LOGO), Storage::disk(config('app.empresas_disco'))->get($ruta));

        $this->seed(EmpresaSeeder::class);
        $this->assertSame([$ruta], Storage::disk(config('app.empresas_disco'))->allFiles('empresas/1'));

        // El portal muestra el logo solo con el plan Pro.
        $this->get('/e/antonella-tours/logo')->assertNotFound();
        DB::table('organizaciones')->where('id', EmpresaSeeder::ORGANIZACION_ID)->update(['plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()]);
        app(DirectorioEmpresas::class)->olvidar();
        $this->get('/e/antonella-tours/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_no_reemplaza_el_logo_del_panel_y_restaura_el_archivo_perdido(): void
    {
        $disco = Storage::disk(config('app.empresas_disco'));
        $this->seed(EmpresaSeeder::class);
        $disco->put('empresas/1/logo-del-panel.webp', 'subido desde el panel');
        DB::table('organizaciones')->where('id', 1)->update(['logo_ruta' => 'empresas/1/logo-del-panel.webp']);

        $this->seed(EmpresaSeeder::class);
        $this->assertSame('subido desde el panel', $disco->get('empresas/1/logo-del-panel.webp'));

        // Si el archivo se perdió (p. ej. se borró el volumen), vuelve a la misma ruta.
        $disco->delete('empresas/1/logo-del-panel.webp');
        $this->seed(EmpresaSeeder::class);
        $this->assertSame(file_get_contents(EmpresaSeeder::LOGO), $disco->get('empresas/1/logo-del-panel.webp'));
        $this->assertSame('empresas/1/logo-del-panel.webp', DB::table('organizaciones')->where('id', 1)->value('logo_ruta'));
    }

    public function test_rechaza_un_logo_que_el_panel_no_aceptaria(): void
    {
        $this->seed(EmpresaSeeder::class);
        DB::table('organizaciones')->where('id', 1)->update(['logo_ruta' => null]);
        $grande = UploadedFile::fake()->image('grande.png', 1500, 300)->getPathname();

        $this->expectExceptionMessage('debe ser PNG, JPG o WebP, de hasta 1 MB y 1024×1024 px');
        try {
            (new EmpresaSeeder)->cargarLogo($grande);
        } finally {
            $this->assertNull(DB::table('organizaciones')->where('id', 1)->value('logo_ruta'));
        }
    }

    public function test_demo_password_protege_las_cuentas_demo_y_reemplaza_solo_la_contrasena_por_defecto(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertTrue(Hash::check('password', DB::table('usuarios')->where('email', 'plataforma@tourismcloud.test')->value('password')));
        DB::table('usuarios')->where('email', 'turista@tourismcloud.test')->update(['password' => Hash::make('cambiada-por-la-turista')]);

        config(['app.demo_password' => 'Clave-Servidor-2026']);
        $this->seed(DatabaseSeeder::class);

        $clave = fn (string $correo): string => DB::table('usuarios')->where('email', $correo)->value('password');
        $this->assertTrue(Hash::check('Clave-Servidor-2026', $clave('plataforma@tourismcloud.test')));
        $this->assertTrue(Hash::check('Clave-Servidor-2026', $clave('admin@tourismcloud.test')));
        $this->assertTrue(Hash::check('cambiada-por-la-turista', $clave('turista@tourismcloud.test')));
        $this->assertSame(0, DB::table('usuarios')->whereNotNull('password')->get(['password'])
            ->filter(fn ($usuario) => Hash::check('password', $usuario->password))->count());
        $this->post('/login', ['email' => 'plataforma@tourismcloud.test', 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_rechaza_una_demo_password_corta(): void
    {
        $this->seed(EmpresaSeeder::class);
        config(['app.demo_password' => 'corta']);

        $this->expectExceptionMessage('DEMO_PASSWORD debe tener al menos 12 caracteres');
        $this->seed(BackendSeeder::class);
    }

    public function test_en_produccion_solo_carga_las_cuentas_demo_con_datos_demo_y_una_demo_password(): void
    {
        $this->app['env'] = 'production';
        // db:seed pide confirmación en producción: se invoca el seeder directamente.
        $sembrar = fn () => $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();

        $sembrar();
        $this->assertSame(1, DB::table('organizaciones')->count());
        $this->assertSame(0, DB::table('usuarios')->whereNotNull('password')->count());

        config(['app.datos_demo' => true]);
        try {
            $sembrar();
            $this->fail('Se esperaba que DEMO_PASSWORD fuera obligatoria.');
        } catch (\RuntimeException $error) {
            $this->assertSame('DEMO_PASSWORD es obligatoria para cargar las cuentas de demostración fuera de local.', $error->getMessage());
        }
        $this->assertSame(0, DB::table('usuarios')->whereNotNull('password')->count());

        config(['app.demo_password' => 'Clave-Nube-Demo-2026']);
        $sembrar();
        $this->assertSame(2, DB::table('organizaciones')->count());
        $this->assertTrue(Hash::check('Clave-Nube-Demo-2026', DB::table('usuarios')->where('email', 'admin@tourismcloud.test')->value('password')));
    }
}
