<?php

namespace Tests\Feature;

use App\Modules\SolicitudesIA\Repositories\CredencialesFirestore;
use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Google\Auth\Credentials\ExternalAccountCredentials;
use Google\Auth\FetchAuthTokenInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Psr\Http\Message\RequestInterface;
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
            'firestore.credentials_json' => null,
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

    public function test_firestore_real_usa_el_token_de_la_plataforma_y_lo_reutiliza(): void
    {
        config(['firestore.emulator_host' => null]);
        $origen = Mockery::mock(FetchAuthTokenInterface::class);
        $origen->shouldReceive('fetchAuthToken')->once()->andReturn(['access_token' => 'token-cloud-run', 'expires_in' => 3599]);
        $this->partialMock(CredencialesFirestore::class, fn ($credenciales) => $credenciales->shouldReceive('credenciales')->once()->andReturn($origen));
        Http::preventStrayRequests();
        Http::fake(['https://firestore.googleapis.com/*' => Http::response(['name' => 'doc'])]);

        $repositorio = app(SolicitudIARepository::class);
        $repositorio->crear(['estado' => 'pendiente']);
        $repositorio->crear(['estado' => 'pendiente']);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $peticion): bool => str_starts_with($peticion->url(), 'https://firestore.googleapis.com/v1/projects/demo-tourismcloud/')
            && $peticion->hasHeader('Authorization', 'Bearer token-cloud-run'));
    }

    /** @return array<string, mixed> Configuración de federación AWS → GCP, como la genera gcloud (sin secretos). */
    private static function federacionAws(): array
    {
        return [
            'type' => 'external_account',
            'audience' => '//iam.googleapis.com/projects/123/locations/global/workloadIdentityPools/aws/providers/ecs',
            'subject_token_type' => 'urn:ietf:params:aws:token-type:aws4_request',
            'token_url' => 'https://sts.googleapis.com/v1/token',
            'service_account_impersonation_url' => 'https://iamcredentials.googleapis.com/v1/projects/-/serviceAccounts/ai@demo.iam.gserviceaccount.com:generateAccessToken',
            'credential_source' => [
                'environment_id' => 'aws1',
                'regional_cred_verification_url' => 'https://sts.{region}.amazonaws.com?Action=GetCallerIdentity&Version=2011-06-15',
            ],
        ];
    }

    public function test_la_federacion_desde_aws_se_configura_con_una_variable_sin_archivos(): void
    {
        config([
            'firestore.credentials_json' => json_encode(self::federacionAws()),
            'firestore.credentials_path' => sys_get_temp_dir().'/no-existe-'.uniqid().'.json',
        ]);

        // La variable tiene prioridad: no se busca el archivo.
        $this->assertInstanceOf(ExternalAccountCredentials::class, app(CredencialesFirestore::class)->credenciales());
    }

    public function test_la_federacion_pide_el_alcance_que_exige_la_suplantacion_de_la_cuenta(): void
    {
        // Origen de archivo en lugar de AWS para no depender de los metadatos de ECS; el flujo STS → iamcredentials
        // es el mismo. Con solo el alcance de datastore, iamcredentials responde 403 (insufficient scopes).
        $identidad = tempnam(sys_get_temp_dir(), 'identidad');
        file_put_contents($identidad, 'token-de-la-plataforma');
        $federacion = ['credential_source' => ['file' => $identidad]] + self::federacionAws();
        $federacion['subject_token_type'] = 'urn:ietf:params:oauth:token-type:jwt';
        config(['firestore.credentials_json' => json_encode($federacion)]);

        $peticiones = [];
        $http = function (RequestInterface $peticion) use (&$peticiones) {
            $peticiones[] = $peticion;

            return count($peticiones) === 1
                ? new Response(200, [], json_encode(['access_token' => 'token-federado', 'expires_in' => 3600, 'token_type' => 'Bearer']))
                : new Response(200, [], json_encode(['accessToken' => 'token-de-la-cuenta', 'expireTime' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)]));
        };

        try {
            $token = app(CredencialesFirestore::class)->credenciales()->fetchAuthToken($http);
        } finally {
            unlink($identidad);
        }

        $this->assertSame('token-de-la-cuenta', $token['access_token']);
        $this->assertCount(2, $peticiones);
        parse_str((string) $peticiones[0]->getBody(), $sts);
        $this->assertSame('https://sts.googleapis.com/v1/token', (string) $peticiones[0]->getUri());
        $this->assertSame('https://www.googleapis.com/auth/cloud-platform', $sts['scope']);
        $this->assertStringContainsString(':generateAccessToken', (string) $peticiones[1]->getUri());
        $this->assertSame('Bearer token-federado', $peticiones[1]->getHeaderLine('Authorization'));
        $this->assertSame(['https://www.googleapis.com/auth/cloud-platform'], json_decode((string) $peticiones[1]->getBody(), true)['scope']);
    }

    public function test_la_variable_de_federacion_no_acepta_claves_ni_texto_invalido(): void
    {
        config(['firestore.emulator_host' => null]);
        Http::preventStrayRequests();
        Http::fake();

        $claveDeServicio = json_encode(['type' => 'service_account', 'private_key' => 'no-se-acepta', 'client_email' => 'ai@demo.iam.gserviceaccount.com']);
        foreach ([$claveDeServicio, '{no es json'] as $valor) {
            config(['firestore.credentials_json' => $valor]);
            try {
                app(SolicitudIARepository::class)->crear(['estado' => 'pendiente']);
                $this->fail('Se esperaba un error de credenciales.');
            } catch (RuntimeException $error) {
                $this->assertSame('GOOGLE_CREDENCIALES_FEDERACION debe contener una configuración de federación de identidades (external_account).', $error->getMessage());
            }
        }

        Http::assertNothingSent();
    }

    public function test_la_federacion_desde_aws_se_configura_con_un_archivo_sin_secretos(): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'federacion');
        file_put_contents($archivo, json_encode(self::federacionAws()));

        try {
            config(['firestore.credentials_path' => $archivo]);
            $this->assertInstanceOf(ExternalAccountCredentials::class, app(CredencialesFirestore::class)->credenciales());
        } finally {
            unlink($archivo);
        }
    }

    public function test_un_archivo_de_credenciales_inexistente_falla_sin_consultar_firestore(): void
    {
        config(['firestore.emulator_host' => null, 'firestore.credentials_path' => sys_get_temp_dir().'/no-existe-'.uniqid().'.json']);
        Http::preventStrayRequests();
        Http::fake();

        try {
            app(SolicitudIARepository::class)->crear(['estado' => 'pendiente']);
            $this->fail('Se esperaba un error de credenciales.');
        } catch (RuntimeException $error) {
            $this->assertSame('GOOGLE_APPLICATION_CREDENTIALS no apunta a un archivo de credenciales de Google válido.', $error->getMessage());
        }

        Http::assertNothingSent();
    }
}
