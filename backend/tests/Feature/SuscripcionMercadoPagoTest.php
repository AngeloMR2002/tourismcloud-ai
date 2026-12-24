<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\OrganizacionFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Suscripción del plan Pro con Mercado Pago: pago, aviso firmado, sincronización y cancelación. */
class SuscripcionMercadoPagoTest extends TestCase
{
    use RefreshDatabase;

    private const string API = 'https://api.mercadopago.test';

    private const string SECRETO = 'secreto-del-webhook-de-prueba';

    private Organizacion $empresa;

    private Usuario $admin;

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
        config(['services.mercadopago' => ['access_token' => 'TEST-token', 'webhook_secret' => self::SECRETO, 'url' => self::API]]);

        $this->empresa = OrganizacionFactory::new()->create(['nombre' => 'Chimbote Tours']);
        $this->admin = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador', 'organizacion_id' => $this->empresa->id]));
    }

    /** @return array<string, mixed> */
    private function suscripcion(string $estado, array $datos = []): array
    {
        return array_replace([
            'id' => 'pre-123', 'status' => $estado, 'external_reference' => 'organizacion-'.$this->empresa->id,
            'next_payment_date' => now()->addMonth()->format('Y-m-d\TH:i:s.vP'),
            'auto_recurring' => ['frequency' => 1, 'frequency_type' => 'months', 'transaction_amount' => 99, 'currency_id' => 'PEN'],
        ], $datos);
    }

    /** @return array<string, string> */
    private function cabecerasFirmadas(string $dataId, string $idPeticion = 'req-1', string $ts = '1766160000'): array
    {
        $firma = hash_hmac('sha256', 'id:'.strtolower($dataId).';request-id:'.$idPeticion.';ts:'.$ts.';', self::SECRETO);

        return ['x-signature' => "ts={$ts},v1={$firma}", 'x-request-id' => $idPeticion];
    }

    private function aviso(string $tipo, string $dataId, ?array $cabeceras = null)
    {
        return $this->withHeaders($cabeceras ?? $this->cabecerasFirmadas($dataId))
            ->postJson('/webhooks/mercadopago?data.id='.$dataId.'&type='.$tipo, ['type' => $tipo, 'data' => ['id' => $dataId]]);
    }

    public function test_la_empresa_va_a_pagar_y_queda_pendiente(): void
    {
        Http::fake([self::API.'/preapproval' => Http::response(['id' => 'pre-123', 'init_point' => 'https://www.mercadopago.com.pe/subscriptions/checkout?preapproval_id=pre-123'])]);

        $this->actingAs($this->admin)->get(route('admin.empresa.editar'))->assertOk()
            ->assertSee(__('company_plan.subscribe_button', ['price' => 99]))
            ->assertSee('data-tc-usd-reference="99"', false)->assertSee(__('company_plan.charged_in_soles'));
        $this->post(route('admin.empresa.plan.suscribir'), ['correo_pago' => 'comprador@testuser.test'])
            ->assertRedirect('https://www.mercadopago.com.pe/subscriptions/checkout?preapproval_id=pre-123');

        Http::assertSent(fn (PeticionHttp $peticion) => $peticion->method() === 'POST'
            && $peticion->hasHeader('Authorization', 'Bearer TEST-token') && $peticion->hasHeader('X-Idempotency-Key')
            && $peticion['external_reference'] === 'organizacion-'.$this->empresa->id && $peticion['payer_email'] === 'comprador@testuser.test'
            && $peticion['auto_recurring']['transaction_amount'] == 99 && $peticion['auto_recurring']['currency_id'] === 'PEN'
            && $peticion['back_url'] === route('admin.empresa.editar'));

        $empresa = $this->empresa->fresh();
        $this->assertSame(['pre-123', 'pending', 'gratis'], [$empresa->mp_suscripcion_id, $empresa->mp_suscripcion_estado, $empresa->planVigente()]);
    }

    public function test_sin_token_o_si_mercado_pago_falla_no_se_crea_nada(): void
    {
        config(['services.mercadopago.access_token' => null]);
        $this->actingAs($this->admin)->get(route('admin.empresa.editar'))->assertSee(__('company_plan.payment_unavailable'));
        $this->post(route('admin.empresa.plan.suscribir'), ['correo_pago' => 'a@b.test'])->assertSessionHas('error', __('company_plan.payment_unavailable'));

        config(['services.mercadopago.access_token' => 'TEST-token']);
        Http::fake([self::API.'/*' => Http::response(['message' => 'invalid'], 400)]);
        $this->post(route('admin.empresa.plan.suscribir'), ['correo_pago' => 'a@b.test'])->assertSessionHas('error', __('company_plan.payment_failed'));
        $this->post(route('admin.empresa.plan.suscribir'), ['correo_pago' => 'no-es-correo'])->assertSessionHasErrors('correo_pago');
        $this->assertNull($this->empresa->fresh()->mp_suscripcion_id);
    }

    public function test_el_aviso_firmado_activa_el_plan_pro_consultando_la_api(): void
    {
        $this->empresa->update(['mp_suscripcion_id' => 'pre-123', 'mp_suscripcion_estado' => 'pending']);
        Http::fake([self::API.'/preapproval/pre-123' => Http::response($this->suscripcion('authorized'))]);

        $this->aviso('subscription_preapproval', 'pre-123')->assertOk();
        // Repetir el aviso no tiene efecto doble.
        $this->aviso('subscription_preapproval', 'pre-123')->assertOk();

        $empresa = $this->empresa->fresh();
        $this->assertSame(['pro', 'authorized', 10], [$empresa->planVigente(), $empresa->mp_suscripcion_estado, $empresa->limitePersonal()]);
        $this->assertSame(now()->addMonth()->addDays(3)->toDateString(), $empresa->plan_vence_el->toDateString());
        $this->assertSame(now()->addMonth()->toDateString(), $empresa->mp_proximo_cobro_el->toDateString());
    }

    public function test_detras_del_gateway_se_firma_con_el_identificador_original_de_mercado_pago(): void
    {
        $this->empresa->update(['mp_suscripcion_id' => 'pre-123', 'mp_suscripcion_estado' => 'pending']);
        Http::fake([self::API.'/preapproval/pre-123' => Http::response($this->suscripcion('authorized'))]);
        $firmadas = $this->cabecerasFirmadas('pre-123', 'id-de-mercado-pago');

        // El gateway reemplaza X-Request-ID por el suyo y reenvía el original en X-Request-ID-Cliente.
        $this->aviso('subscription_preapproval', 'pre-123', [...$firmadas, 'x-request-id' => 'id-del-gateway-0001'])->assertUnauthorized();
        $this->aviso('subscription_preapproval', 'pre-123', [
            ...$firmadas, 'x-request-id' => 'id-del-gateway-0002', 'X-Request-ID-Cliente' => 'id-de-mercado-pago',
        ])->assertOk();

        $this->assertSame('pro', $this->empresa->fresh()->planVigente());
    }

    public function test_sin_data_id_en_la_url_se_firma_sin_el_y_se_usa_el_del_cuerpo(): void
    {
        $this->empresa->update(['mp_suscripcion_id' => 'pre-123', 'mp_suscripcion_estado' => 'pending']);
        Http::fake([self::API.'/preapproval/pre-123' => Http::response($this->suscripcion('authorized'))]);
        $ts = '1766160000';
        $firma = hash_hmac('sha256', 'request-id:req-1;ts:'.$ts.';', self::SECRETO);

        $this->withHeaders(['x-signature' => "ts={$ts},v1={$firma}", 'x-request-id' => 'req-1'])
            ->postJson('/webhooks/mercadopago', ['type' => 'subscription_preapproval', 'data' => ['id' => 'pre-123']])
            ->assertOk();

        $this->assertSame('pro', $this->empresa->fresh()->planVigente());
    }

    public function test_un_aviso_sin_firma_valida_se_rechaza_sin_consultar_nada(): void
    {
        Http::fake();
        $valida = $this->cabecerasFirmadas('pre-123');

        $this->aviso('subscription_preapproval', 'pre-123', ['x-request-id' => 'req-1'])->assertUnauthorized();
        $this->aviso('subscription_preapproval', 'pre-123', [...$valida, 'x-request-id' => 'otra'])->assertUnauthorized();
        $this->aviso('subscription_preapproval', 'pre-999', $valida)->assertUnauthorized();
        config(['services.mercadopago.webhook_secret' => null]);
        $this->aviso('subscription_preapproval', 'pre-123', $valida)->assertUnauthorized();

        Http::assertNothingSent();
        $this->assertSame('gratis', $this->empresa->fresh()->planVigente());
    }

    public function test_el_cobro_mensual_renueva_y_un_error_de_la_api_pide_reintento(): void
    {
        $this->empresa->update(['mp_suscripcion_id' => 'pre-123', 'mp_suscripcion_estado' => 'authorized', 'plan' => 'pro', 'plan_vence_el' => now()->addDays(2)->toDateString()]);
        Http::fake([
            self::API.'/authorized_payments/7001' => Http::response(['id' => 7001, 'preapproval_id' => 'pre-123', 'status' => 'processed']),
            self::API.'/authorized_payments/7002' => Http::response([], 500),
            self::API.'/preapproval/pre-123' => Http::response($this->suscripcion('authorized', ['next_payment_date' => now()->addDays(30)->toIso8601String()])),
        ]);

        $this->aviso('subscription_authorized_payment', '7001')->assertOk();
        $this->assertSame(now()->addDays(33)->toDateString(), $this->empresa->fresh()->plan_vence_el->toDateString());

        $this->aviso('subscription_authorized_payment', '7002')->assertStatus(503);
    }

    public function test_solo_activa_la_suscripcion_de_su_empresa_y_por_el_precio_del_plan(): void
    {
        $otra = OrganizacionFactory::new()->create();
        Http::fake([
            self::API.'/preapproval/barata' => Http::response($this->suscripcion('authorized', ['id' => 'barata', 'auto_recurring' => ['transaction_amount' => 1, 'currency_id' => 'PEN']])),
            self::API.'/preapproval/ajena' => Http::response($this->suscripcion('authorized', ['id' => 'ajena', 'external_reference' => 'otra-cosa'])),
            self::API.'/preapproval/vieja' => Http::response($this->suscripcion('cancelled', ['id' => 'vieja', 'external_reference' => 'organizacion-'.$otra->id])),
        ]);
        $otra->update(['mp_suscripcion_id' => 'actual', 'mp_suscripcion_estado' => 'pending']);

        $this->aviso('subscription_preapproval', 'barata')->assertOk();
        $this->aviso('subscription_preapproval', 'ajena')->assertOk();
        $this->aviso('subscription_preapproval', 'vieja')->assertOk();

        $this->assertSame(['gratis', null], [$this->empresa->fresh()->planVigente(), $this->empresa->fresh()->mp_suscripcion_id]);
        $this->assertSame(['actual', 'pending'], [$otra->fresh()->mp_suscripcion_id, $otra->fresh()->mp_suscripcion_estado]);
    }

    public function test_al_volver_del_pago_se_sincroniza_y_la_empresa_puede_cancelar(): void
    {
        $this->empresa->update(['mp_suscripcion_id' => 'pre-123', 'mp_suscripcion_estado' => 'pending']);
        Http::fake([
            self::API.'/preapproval/pre-123' => Http::sequence()
                ->push($this->suscripcion('authorized'))
                ->push(['id' => 'pre-123', 'status' => 'cancelled'])
                ->push($this->suscripcion('cancelled', ['next_payment_date' => null])),
        ]);

        $this->actingAs($this->admin)->get(route('admin.empresa.editar', ['preapproval_id' => 'pre-123']))->assertOk()
            ->assertSee(__('company_plan.statuses.authorized'))->assertSee(__('company_plan.cancel_button'));
        $vence = $this->empresa->fresh()->plan_vence_el->toDateString();

        $this->delete(route('admin.empresa.plan.cancelar'))->assertSessionHas('exito', __('company_plan.cancelled'));
        Http::assertSent(fn (PeticionHttp $peticion) => $peticion->method() === 'PUT' && $peticion['status'] === 'cancelled');

        $empresa = $this->empresa->fresh();
        $this->assertSame(['cancelled', 'pro', $vence], [$empresa->mp_suscripcion_estado, $empresa->planVigente(), $empresa->plan_vence_el->toDateString()]);
        $this->get(route('admin.empresa.editar'))->assertSee(__('company_plan.cancelled_hint'))->assertSee(__('company_plan.subscribe_button', ['price' => 99]));
        $this->delete(route('admin.empresa.plan.cancelar'))->assertSessionHas('error', __('company_plan.no_subscription'));
    }

    public function test_el_comando_de_respaldo_activa_y_revierte_pro_sin_tocar_la_suscripcion(): void
    {
        $this->empresa->update(['mp_suscripcion_id' => 'pre-123', 'mp_suscripcion_estado' => 'cancelled']);

        $this->artisan('planes:activar-pro', ['suscriptor' => $this->empresa->slug, '--dias' => 15])->assertSuccessful();
        $empresa = $this->empresa->fresh();
        $this->assertSame(['pro', now()->addDays(15)->toDateString(), 'cancelled'],
            [$empresa->planVigente(), $empresa->plan_vence_el->toDateString(), $empresa->mp_suscripcion_estado]);

        $this->artisan('planes:activar-pro', ['suscriptor' => (string) $this->empresa->id, '--revertir' => true])->assertSuccessful();
        $this->assertSame('gratis', $this->empresa->fresh()->planVigente());

        $this->artisan('planes:activar-pro', ['suscriptor' => 'no-existe'])->assertFailed();
        $this->artisan('planes:activar-pro', ['suscriptor' => $this->empresa->slug, '--dias' => 0])->assertFailed();
        Http::assertNothingSent();
    }

    public function test_la_plataforma_solo_ve_el_estado_de_la_suscripcion(): void
    {
        $plataforma = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador_plataforma', 'organizacion_id' => null]));
        $this->empresa->update(['mp_suscripcion_id' => 'pre-123', 'mp_suscripcion_estado' => 'authorized', 'plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()]);

        $this->actingAs($plataforma)->get(route('plataforma.empresas.index'))->assertSee(__('company_plan.statuses.authorized'));
        $this->get(route('plataforma.empresas.editar', $this->empresa))->assertSee(__('company_plan.platform_hint'))
            ->assertDontSee(__('company_plan.subscribe_button', ['price' => 99]));
        $this->post(route('admin.empresa.plan.suscribir'), ['correo_pago' => 'a@b.test'])->assertForbidden();
    }
}
