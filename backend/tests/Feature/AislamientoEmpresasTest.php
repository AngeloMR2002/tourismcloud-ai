<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\OrganizacionFactory;
use Database\Factories\UserFactory;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionSaliente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Aislamiento entre empresas desde el backend: la identidad firmada nunca toma la empresa de la petición,
 * y las rutas propias (usuarios, empresas) tratan un recurso de otra empresa igual que uno inexistente.
 */
class AislamientoEmpresasTest extends TestCase
{
    use RefreshDatabase;

    private const INEXISTENTE = 999999;

    private string $secretoCatalogo;

    private string $secretoItinerary;

    private Organizacion $antonella;

    private Organizacion $andes;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Estas pruebas requieren PostgreSQL y una base exclusiva cuyo nombre termine en _test.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->secretoCatalogo = str_repeat('c', 40);
        $this->secretoItinerary = str_repeat('i', 40);
        config([
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.identidad.secreto' => $this->secretoCatalogo,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => $this->secretoItinerary,
            'app.debug' => false,
        ]);
        Http::preventStrayRequests();
        $pagina = ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0];
        Http::fake(fn (PeticionSaliente $peticion) => Http::response(match (true) {
            str_contains($peticion->url(), '/opciones') => ['data' => ['destinos' => [], 'categorias' => []]],
            $peticion->hasHeader('Authorization') && ! str_contains($peticion->url(), '/consulta-catalogo/') => ['data' => [], 'meta' => $pagina],
            default => ['data' => ['data' => []] + $pagina],
        }));

        $this->antonella = OrganizacionFactory::new()->create(['nombre' => 'Antonella', 'slug' => 'antonella']);
        $this->andes = OrganizacionFactory::new()->create(['nombre' => 'Andes', 'slug' => 'andes']);
        config(['app.empresa_organizacion_id' => $this->antonella->id]);
    }

    private function usuario(string $rol, ?Organizacion $empresa = null): Usuario
    {
        return Usuario::create(UserFactory::new()->raw(['rol' => $rol, 'organizacion_id' => $empresa?->id]));
    }

    /** @return list<array{PeticionSaliente, object}> */
    private function firmadas(): array
    {
        $firmadas = [];
        foreach (Http::recorded() as [$peticion]) {
            if (! $peticion->hasHeader('Authorization')) {
                continue;
            }
            $secreto = str_starts_with($peticion->url(), 'https://catalogo.test') ? $this->secretoCatalogo : $this->secretoItinerary;
            $firmadas[] = [$peticion, JWT::decode(substr($peticion->header('Authorization')[0], 7), new Key($secreto, 'HS256'))];
        }

        return $firmadas;
    }

    public function test_el_personal_firma_siempre_su_empresa_aunque_visite_otro_portal_o_cambie_la_url(): void
    {
        $operador = $this->usuario('operador_turistico', $this->antonella);

        $this->actingAs($operador)->get('/e/andes/catalogo/atractivos')->assertOk();
        $this->actingAs($operador)->get("/operador/atractivos?organizacion_id={$this->andes->id}")->assertOk();
        $this->actingAs($this->usuario('administrador', $this->antonella))
            ->get("/admin/destinos?organizacion_id={$this->andes->id}")->assertOk();

        $firmadas = $this->firmadas();
        $this->assertNotEmpty($firmadas);
        foreach ($firmadas as [$peticion, $claims]) {
            $this->assertSame((string) $this->antonella->id, $claims->org, $peticion->url());
            $this->assertStringNotContainsString('organizacion_id', $peticion->url());
        }
    }

    public function test_el_turista_firma_sin_empresa(): void
    {
        $this->actingAs($this->usuario('turista'))->get("/itinerarios?organizacion_id={$this->andes->id}")->assertOk();

        $firmadas = $this->firmadas();
        $this->assertNotEmpty($firmadas);
        foreach ($firmadas as [$peticion, $claims]) {
            $this->assertNull($claims->org);
            $this->assertStringNotContainsString('organizacion_id', $peticion->url());
        }
    }

    public function test_el_portal_de_una_empresa_ignora_la_empresa_que_envia_el_visitante(): void
    {
        $this->get("/e/antonella/catalogo/atractivos?organizacion_id={$this->andes->id}")->assertOk();

        Http::assertSent(fn (PeticionSaliente $peticion): bool => str_contains($peticion->url(), 'organizacion_id='.$this->antonella->id));
        Http::assertNotSent(fn (PeticionSaliente $peticion): bool => str_contains($peticion->url(), 'organizacion_id='.$this->andes->id));
    }

    /** @return array<string, array{string, string, string}> */
    public static function rutasDeUsuarios(): array
    {
        return [
            'ver' => ['GET', '/admin/usuarios/%d', 'administrador'],
            'editar' => ['GET', '/admin/usuarios/%d/edit', 'administrador'],
            'actualizar' => ['PUT', '/admin/usuarios/%d', 'administrador'],
            'eliminar' => ['DELETE', '/admin/usuarios/%d', 'administrador'],
            'cambiar estado' => ['PATCH', '/admin/usuarios/%d/estado', 'administrador'],
            'editar empresa' => ['GET', '/plataforma/empresas/%d/editar', 'empresa'],
            'actualizar empresa' => ['PUT', '/plataforma/empresas/%d', 'empresa'],
            'estado de empresa' => ['PATCH', '/plataforma/empresas/%d/estado', 'empresa'],
            'aprobar empresa' => ['PATCH', '/plataforma/empresas/%d/aprobar', 'empresa'],
            'rechazar empresa' => ['PATCH', '/plataforma/empresas/%d/rechazar', 'empresa'],
        ];
    }

    #[DataProvider('rutasDeUsuarios')]
    public function test_un_administrador_de_empresa_no_distingue_un_recurso_ajeno_de_uno_inexistente(string $metodo, string $ruta, string $recurso): void
    {
        $administrador = $this->usuario('administrador', $this->antonella);
        $ajeno = $recurso === 'empresa' ? $this->andes->id : $this->usuario('operador_turistico', $this->andes)->id;
        $datos = ['nombre' => 'Intruso', 'apellido' => 'Intruso', 'email' => 'intruso@example.test', 'rol' => 'operador_turistico',
            'estado' => 'inactivo', 'idioma' => 'es', 'motivo' => 'Motivo suficientemente largo'];
        $antes = $this->instantanea();

        $conAjeno = $this->actingAs($administrador)->json($metodo, sprintf($ruta, $ajeno), $datos);
        $conInexistente = $this->actingAs($administrador)->json($metodo, sprintf($ruta, self::INEXISTENTE), $datos);

        $this->assertFalse($conAjeno->isSuccessful() || $conAjeno->isRedirection());
        $this->assertSame($conInexistente->getStatusCode(), $conAjeno->getStatusCode());
        $this->assertSame($conInexistente->json(), $conAjeno->json());
        $this->assertSame($antes, $this->instantanea());
    }

    /** @return array<string, string> */
    private function instantanea(): array
    {
        return [
            'usuarios' => md5(json_encode(DB::table('usuarios')->orderBy('id')->get())),
            'organizaciones' => md5(json_encode(DB::table('organizaciones')->orderBy('id')->get())),
        ];
    }
}
