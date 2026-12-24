<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Plan de los turistas: itinerarios con IA por semana (Gratis 3, Pro 5) y suscripción Pro con Mercado Pago. */
class PlanIATuristaTest extends TestCase
{
    use RefreshDatabase;

    private const string API = 'https://api.mercadopago.test';

    private const string SECRETO = 'secreto-del-webhook-de-prueba';

    private const string GENERAR = 'https://ai.test/api/ia/itinerarios/generar';

    private const array DATOS = ['destino_id' => '4', 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10'];

    private Usuario $turista;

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
        Http::preventStrayRequests();
        config([
            'services.ai.url' => 'https://ai.test',
            'services.ai.secreto' => self::SECRETO_IA,
            'services.ai.generaciones_por_minuto' => 100,
            'services.ai.generaciones_por_hora' => 100,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => str_repeat('i', 32),
            'services.mercadopago' => ['access_token' => 'TEST-token', 'webhook_secret' => self::SECRETO, 'url' => self::API],
        ]);

        $this->turista = Usuario::create(UserFactory::new()->raw(['rol' => 'turista', 'estado' => 'activo']));
    }

    private function simularIA($respuesta = null): void
    {
        Http::fake([
            'https://itinerary.test/api/turista/contexto-generacion' => Http::response(['data' => [
                'preferencias' => null, 'reglas_composicion' => ['separacion_visitas_min' => 30],
            ]]),
            self::GENERAR => $respuesta ?? Http::response(['solicitud_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6', 'resultado' => ['dias' => []]], 201),
            self::API.'/*' => Http::response(['message' => 'no esperado'], 500),
        ]);
    }

    private function generar()
    {
        return $this->actingAs($this->turista)->post(route('itinerarios.personalizado.generar'), self::DATOS);
    }

    private function generacionesEnviadas(): int
    {
        return Http::recorded(fn (PeticionHttp $peticion): bool => $peticion->url() === self::GENERAR)->count();
    }

    /** @return array<string, mixed> */
    private function suscripcion(string $estado, array $datos = []): array
    {
        return array_replace([
            'id' => 'pre-ia-1', 'status' => $estado, 'external_reference' => 'usuario-'.$this->turista->id,
            'next_payment_date' => now()->addMonth()->format('Y-m-d\TH:i:s.vP'),
            'auto_recurring' => ['frequency' => 1, 'frequency_type' => 'months', 'transaction_amount' => 9.9, 'currency_id' => 'PEN'],
        ], $datos);
    }

    private function aviso(string $dataId)
    {
        $firma = hash_hmac('sha256', 'id:'.$dataId.';request-id:req-1;ts:1766160000;', self::SECRETO);

        return $this->withHeaders(['x-signature' => "ts=1766160000,v1={$firma}", 'x-request-id' => 'req-1'])
            ->postJson('/webhooks/mercadopago?data.id='.$dataId.'&type=subscription_preapproval', ['type' => 'subscription_preapproval', 'data' => ['id' => $dataId]]);
    }

    public function test_el_plan_gratis_permite_tres_itinerarios_por_semana_sin_llamar_a_la_ia_despues(): void
    {
        $this->simularIA();

        for ($i = 0; $i < 3; $i++) {
            $this->generar()->assertSessionHasNoErrors();
        }
        $this->generar()->assertSessionHasErrors('generacion');

        $this->assertSame(3, $this->generacionesEnviadas());
        $this->assertSame(3, DB::table('generaciones_ia')->where('usuario_id', $this->turista->id)->count());
        $this->get(route('turista.plan.mostrar'))->assertOk()->assertSee(trans_choice('tourist_plan.remaining', 0));
    }

    public function test_el_plan_pro_permite_cinco_itinerarios_por_semana(): void
    {
        $this->turista->update(['plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()]);
        $this->simularIA();

        for ($i = 0; $i < 5; $i++) {
            $this->generar()->assertSessionHasNoErrors();
        }
        $this->generar()->assertSessionHasErrors('generacion');

        $this->assertSame(5, $this->generacionesEnviadas());
    }

    public function test_una_generacion_fallida_no_cuenta(): void
    {
        $this->simularIA(Http::response(['error' => 'no disponible'], 503));

        $this->generar()->assertServiceUnavailable();

        $this->assertSame(0, DB::table('generaciones_ia')->count());
    }

    public function test_la_cuota_se_renueva_el_lunes_a_medianoche_de_lima(): void
    {
        $this->simularIA();
        // Domingo 20/12/2026 23:30 en Lima = lunes 21/12 04:30 UTC: aún es la semana anterior en Lima.
        $this->travelTo(Carbon::parse('2026-12-20 23:30', 'America/Lima'));
        for ($i = 0; $i < 3; $i++) {
            $this->generar()->assertSessionHasNoErrors();
        }
        $this->generar()->assertSessionHasErrors('generacion');

        $this->travelTo(Carbon::parse('2026-12-21 00:00', 'America/Lima'));
        $this->generar()->assertSessionHasNoErrors();
        $this->assertSame(4, $this->generacionesEnviadas());
    }

    public function test_el_turista_ve_su_plan_y_va_a_pagar_el_plan_pro(): void
    {
        DB::table('generaciones_ia')->insert(['usuario_id' => $this->turista->id, 'created_at' => now()]);
        Http::fake([self::API.'/preapproval' => Http::response(['id' => 'pre-ia-1', 'init_point' => 'https://www.mercadopago.com.pe/subscriptions/checkout?preapproval_id=pre-ia-1'])]);

        $this->actingAs($this->turista)->get(route('turista.plan.mostrar'))->assertOk()
            ->assertSee(__('tourist_plan.usage', ['count' => 1, 'limit' => 3]))
            ->assertSee(__('tourist_plan.subscribe_button', ['price' => '9.90']))
            // Se cobra en soles: el selector de moneda no convierte el plan y el dólar va solo como referencia.
            ->assertSee('data-tc-currency-ignore', false)->assertSee('data-tc-usd-reference="9.90"', false)
            ->assertSee(__('company_plan.charged_in_soles'));
        $this->post(route('turista.plan.suscribir'), ['correo_pago' => 'comprador@testuser.test'])
            ->assertRedirect('https://www.mercadopago.com.pe/subscriptions/checkout?preapproval_id=pre-ia-1');

        Http::assertSent(fn (PeticionHttp $peticion) => $peticion->method() === 'POST'
            && $peticion['external_reference'] === 'usuario-'.$this->turista->id && $peticion['reason'] === 'TourismCloud AI · Plan Pro IA'
            && $peticion['auto_recurring']['transaction_amount'] == 9.9 && $peticion['back_url'] === route('turista.plan.mostrar'));
        $this->assertSame(['pre-ia-1', 'pending'], [$this->turista->fresh()->mp_suscripcion_id, $this->turista->fresh()->mp_suscripcion_estado]);
    }

    public function test_el_aviso_firmado_activa_el_plan_pro_del_turista_y_puede_cancelarlo(): void
    {
        $this->turista->update(['mp_suscripcion_id' => 'pre-ia-1', 'mp_suscripcion_estado' => 'pending']);
        Http::fake([self::API.'/preapproval/pre-ia-1' => Http::sequence()
            ->push($this->suscripcion('authorized'))
            ->push([], 200)
            ->push($this->suscripcion('cancelled', ['next_payment_date' => null]))]);

        $this->aviso('pre-ia-1')->assertOk();
        $turista = $this->turista->fresh();
        $this->assertSame(['pro', 'authorized'], [$turista->planVigente(), $turista->mp_suscripcion_estado]);
        $this->assertSame(now()->addMonth()->addDays(3)->toDateString(), $turista->plan_vence_el->toDateString());

        $this->actingAs($turista)->delete(route('turista.plan.cancelar'))->assertSessionHas('exito', __('company_plan.cancelled'));
        $turista = $turista->fresh();
        // Sin más cobros, pero el plan Pro sigue hasta el final del periodo pagado.
        $this->assertSame(['pro', 'cancelled'], [$turista->planVigente(), $turista->mp_suscripcion_estado]);
    }

    public function test_solo_activa_la_suscripcion_de_un_turista_por_el_precio_de_su_plan(): void
    {
        $admin = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador_plataforma']));
        $this->turista->update(['mp_suscripcion_id' => 'pre-ia-1', 'mp_suscripcion_estado' => 'pending']);
        Http::fake([
            self::API.'/preapproval/pre-ia-1' => Http::response($this->suscripcion('authorized', ['auto_recurring' => ['transaction_amount' => 99, 'currency_id' => 'PEN']])),
            self::API.'/preapproval/pre-ia-2' => Http::response($this->suscripcion('authorized', ['id' => 'pre-ia-2', 'external_reference' => 'usuario-'.$admin->id])),
        ]);

        $this->aviso('pre-ia-1')->assertOk();
        $this->aviso('pre-ia-2')->assertOk();

        $this->assertSame('gratis', $this->turista->fresh()->planVigente());
        $this->assertSame(['gratis', null], [$admin->fresh()->plan, $admin->fresh()->mp_suscripcion_id]);
        $this->expectException(QueryException::class);
        $admin->update(['plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()]);
    }

    public function test_el_comando_de_respaldo_activa_el_plan_pro_de_un_turista(): void
    {
        $this->artisan('planes:activar-pro', ['suscriptor' => $this->turista->email, '--turista' => true, '--dias' => 7])->assertSuccessful();
        $this->assertSame('pro', $this->turista->fresh()->planVigente());
        $this->assertSame(now()->addDays(7)->toDateString(), $this->turista->fresh()->plan_vence_el->toDateString());

        $this->artisan('planes:activar-pro', ['suscriptor' => (string) $this->turista->id, '--turista' => true, '--revertir' => true])->assertSuccessful();
        $this->assertSame('gratis', $this->turista->fresh()->planVigente());

        $admin = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador_plataforma']));
        $this->artisan('planes:activar-pro', ['suscriptor' => $admin->email, '--turista' => true])->assertFailed();
    }

    public function test_solo_el_turista_tiene_mi_plan(): void
    {
        $admin = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador_plataforma']));

        $this->actingAs($admin)->get(route('turista.plan.mostrar'))->assertForbidden();
    }
}
