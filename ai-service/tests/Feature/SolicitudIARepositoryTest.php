<?php

namespace Tests\Feature;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SolicitudIARepositoryTest extends TestCase
{
    private const DOCUMENTOS = 'http://firestore:8080/v1/projects/demo-tourismcloud/databases/%28default%29/documents';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'firestore.project_id' => 'demo-tourismcloud',
            'firestore.database_id' => '(default)',
            'firestore.credentials_path' => null,
            'firestore.emulator_host' => 'firestore:8080',
        ]);
    }

    public function test_con_el_emulador_guarda_sin_credenciales_de_google(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::DOCUMENTOS.'/solicitudes_ia?documentId=*' => Http::response(['name' => 'doc'])]);

        $id = app(SolicitudIARepository::class)->crear(['estado' => 'pendiente']);

        Http::assertSent(fn (Request $peticion): bool => $peticion->url() === self::DOCUMENTOS.'/solicitudes_ia?documentId='.$id
            && $peticion->hasHeader('Authorization', 'Bearer owner')
            && $peticion['fields'] === ['estado' => ['stringValue' => 'pendiente']]);
    }

    public function test_una_afirmacion_existente_se_informa_como_reutilizada(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::DOCUMENTOS.'/afirmaciones_usadas?documentId=*' => Http::sequence()
            ->push(['name' => 'doc'])
            ->push(['error' => ['status' => 'ALREADY_EXISTS']], 409)]);
        $repositorio = app(SolicitudIARepository::class);

        $this->assertTrue($repositorio->registrarAfirmacionUsada('clave', 1_900_000_000));
        $this->assertFalse($repositorio->registrarAfirmacionUsada('clave', 1_900_000_000));
        Http::assertSent(fn (Request $peticion): bool => $peticion['fields'] === [
            'expira_en' => ['timestampValue' => '2030-03-17T17:46:40Z'],
        ]);
    }

    public function test_rechaza_el_emulador_en_produccion_sin_enviar_datos(): void
    {
        $this->app['env'] = 'production';
        Http::preventStrayRequests();
        Http::fake();

        try {
            app(SolicitudIARepository::class)->crear(['estado' => 'pendiente']);
            $this->fail('Se esperaba que el emulador se rechazara en producción.');
        } catch (RuntimeException $error) {
            $this->assertSame('El emulador de Firestore no puede usarse en producción.', $error->getMessage());
        }

        Http::assertNothingSent();
    }
}
