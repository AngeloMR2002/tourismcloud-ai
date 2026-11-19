<?php

namespace Tests;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

abstract class PreferenciasPostgresTestCase extends TestCase
{
    protected const string PROPIA = '/api/turista/preferencias/mia';

    protected const string ADMIN = '/api/admin/preferencias';

    protected const string RECIENTES = '/api/proveedor/preferencias/recientes';

    protected string $secretoCatalogo;

    private string $secreto;

    private ?string $esquema = null;

    protected function setUp(): void
    {
        parent::setUp();

        $base = env('PREFERENCIAS_TEST_DB_DATABASE');
        if ($base === null) {
            $this->markTestSkipped('Configura PREFERENCIAS_TEST_DB_DATABASE y las credenciales PostgreSQL de pruebas.');
        }

        self::assertSame('tourism_itinerary_test', $base, 'La suite requiere una base dedicada.');
        $esquema = 'preferencias_test_'.bin2hex(random_bytes(8));
        $this->secreto = bin2hex(random_bytes(32));
        $this->secretoCatalogo = bin2hex(random_bytes(32));

        config()->set([
            'app.debug' => false,
            'database.default' => 'pgsql',
            'database.connections.pgsql' => array_replace(config('database.connections.pgsql'), [
                'url' => null,
                'host' => env('PREFERENCIAS_TEST_DB_HOST', '127.0.0.1'),
                'port' => env('PREFERENCIAS_TEST_DB_PORT', '5432'),
                'database' => $base,
                'username' => env('PREFERENCIAS_TEST_DB_USERNAME', 'postgres'),
                'password' => env('PREFERENCIAS_TEST_DB_PASSWORD', ''),
                'sslmode' => env('PREFERENCIAS_TEST_DB_SSLMODE', 'prefer'),
                'search_path' => $esquema,
            ]),
            'identidad_firmada.secreto' => $this->secreto,
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.secreto' => $this->secretoCatalogo,
        ]);

        DB::purge('pgsql');
        self::assertSame($base, DB::selectOne('SELECT current_database() AS nombre')->nombre);
        DB::statement('CREATE SCHEMA "'.$esquema.'"');
        $this->esquema = $esquema;

        foreach ([
            '0001_01_01_000016_create_preferencias_turista_table.php',
            '0001_01_01_000017_create_preferencia_categoria_table.php',
            '0001_01_01_000018_create_itinerarios_table.php',
            '0001_01_01_000019_create_itinerario_dias_table.php',
            '0001_01_01_000020_create_itinerario_items_table.php',
            '2026_11_19_000001_create_identidad_afirmaciones_cache_table.php',
        ] as $archivo) {
            (require database_path('migrations/'.$archivo))->up();
        }

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->esquema !== null) {
                DB::statement('DROP SCHEMA "'.$this->esquema.'" CASCADE');
                DB::purge('pgsql');
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function enviar(string $metodo, string $ruta, ?array $datos = null, array $afirmacion = []): TestResponse
    {
        $cuerpo = $datos === null ? '' : json_encode((object) $datos, JSON_THROW_ON_ERROR);
        $ahora = time();
        $token = JWT::encode(array_replace([
            'ver' => 1,
            'iss' => 'tourismcloud-monolito',
            'aud' => 'tourismcloud-itinerary',
            'sub' => '42',
            'rol' => 'turista',
            'estado' => 'activo',
            'iat' => $ahora,
            'exp' => $ahora + 30,
            'jti' => bin2hex(random_bytes(16)),
            'method' => $metodo,
            'target' => $ruta,
            'content_type' => 'application/json',
            'body_sha256' => hash('sha256', $cuerpo),
        ], $afirmacion), $this->secreto, 'HS256', 'itinerary-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call($metodo, $ruta, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ], content: $cuerpo);
    }

    protected function datos(array $cambios = []): array
    {
        return array_replace([
            'presupuesto_max' => '500.50',
            'dias_disponibles' => 3,
            'hora_inicio_preferida' => '08:00',
            'hora_fin_preferida' => '18:00',
        ], $cambios);
    }
}
