<?php

namespace Tests\Feature;

use App\Modules\Itinerarios\Mail\ViajeCancelado;
use App\Modules\Itinerarios\Mail\ViajeEnviado;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\OrganizacionFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CalendarioViajesTest extends TestCase
{
    use RefreshDatabase;

    private const ITINERARY = 'https://itinerary.test';

    private Organizacion $antonella;

    private Organizacion $andes;

    private Usuario $turista;

    private Usuario $operador;

    private Usuario $administrador;

    /** Operador asignado al destino 7 en el catálogo simulado (null: el destino no tiene operador). */
    private ?string $operadorDelDestino = null;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql'
            || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'itinerary.url' => self::ITINERARY,
            'itinerary.secreto' => bin2hex(random_bytes(32)),
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.identidad.secreto' => bin2hex(random_bytes(32)),
        ]);
        Http::preventStrayRequests();
        Carbon::setTestNow('2026-12-15 15:00:00');

        $this->antonella = OrganizacionFactory::new()->create(['nombre' => 'Antonella', 'slug' => 'antonella']);
        $this->andes = OrganizacionFactory::new()->create(['nombre' => 'Andes', 'slug' => 'andes']);
        $this->turista = $this->usuario('turista', null, ['nombre' => 'Lucía', 'apellido' => 'Ramos', 'email' => 'lucia@example.test']);
        $this->operador = $this->usuario('operador_turistico', $this->antonella);
        $this->administrador = $this->usuario('administrador', $this->antonella);
        $this->operadorDelDestino = (string) $this->operador->id;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_el_turista_envia_su_plan_con_consentimiento_y_avisa_al_operador_asignado(): void
    {
        Mail::fake();
        $this->fakeServicios(['70' => $this->viaje(estado: 'guardado', envio: null)], enviado: $this->viaje());

        $this->actingAs($this->turista)->post(route('itinerarios.envio.store', 70), ['contacto_telefono' => '987654321'])
            ->assertSessionHasErrors('consentimiento');
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/envio'));

        $this->post(route('itinerarios.envio.store', 70), ['consentimiento' => '1', 'contacto_telefono' => ' +51  987 654 321 '])
            ->assertSessionHasNoErrors()->assertRedirect(route('itinerarios.show', 70));

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::ITINERARY.'/api/turista/itinerarios/70/envio'
            && $request['contacto_telefono'] === '+51 987 654 321');
        Mail::assertSent(ViajeEnviado::class, fn (ViajeEnviado $correo): bool => $correo->hasTo($this->operador->email)
            && $correo->turista === 'Lucía Ramos' && $correo->inicio === '22/12/2026'
            && $correo->enlace === route('operador.calendario.show', 70));
        Mail::assertSentCount(1);
    }

    public function test_un_envio_repetido_no_repite_el_aviso_y_sin_operador_avisa_a_los_administradores(): void
    {
        Mail::fake();
        $this->usuario('administrador', $this->andes);
        $this->operadorDelDestino = null;
        $this->fakeServicios(['70' => $this->viaje(estado: 'guardado', envio: null), '71' => $this->viaje(id: '71')], enviado: $this->viaje());

        $this->actingAs($this->turista)->post(route('itinerarios.envio.store', 71), ['consentimiento' => '1'])->assertRedirect();
        Mail::assertNothingSent();

        $this->post(route('itinerarios.envio.store', 70), ['consentimiento' => '1'])->assertRedirect();
        Mail::assertSent(ViajeEnviado::class, fn (ViajeEnviado $correo): bool => $correo->hasTo($this->administrador->email)
            && $correo->enlace === route('admin.calendario.show', 70));
        Mail::assertSentCount(1);
    }

    public function test_si_el_correo_falla_el_envio_igual_queda_registrado(): void
    {
        $this->fakeServicios(['70' => $this->viaje(estado: 'guardado', envio: null)], enviado: $this->viaje());
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP caído'));
        Log::spy();

        $this->actingAs($this->turista)->post(route('itinerarios.envio.store', 70), ['consentimiento' => '1'])
            ->assertRedirect(route('itinerarios.show', 70))->assertSessionHas('exito', __('trips.sent'));

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $mensaje, array $contexto): bool => $contexto['correo'] === 'ViajeEnviado'
            && ! str_contains(json_encode($contexto), $this->operador->email));
    }

    public function test_el_plan_enviado_queda_bloqueado_y_se_puede_retirar_antes_del_inicio(): void
    {
        $this->fakeServicios(['70' => $this->viaje()]);

        $this->actingAs($this->turista)->get(route('itinerarios.show', 70))->assertOk()
            ->assertSee(__('trips.sent_to_agency'))->assertSee(route('itinerarios.envio.destroy', 70), false)
            ->assertDontSee(route('itinerarios.items.update', [70, 90]), false)
            ->assertDontSee(route('itinerarios.items.store', 70), false)
            ->assertDontSee(__('modules.delete_itinerary'))
            ->assertSee('<dialog id="dialogo-retirar" class="tc-dialog"', false)->assertDontSee('dialogo-eliminar', false)
            ->assertDontSee('confirm(', false);

        $this->delete(route('itinerarios.envio.destroy', 70))->assertRedirect(route('itinerarios.show', 70));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE'
            && $request->url() === self::ITINERARY.'/api/turista/itinerarios/70/envio');
    }

    public function test_el_plan_atendido_muestra_su_estado_y_ya_no_se_puede_retirar(): void
    {
        $this->fakeServicios(['70' => $this->viaje(atendido: true)]);

        $this->actingAs($this->turista)->get(route('itinerarios.show', 70))->assertOk()
            ->assertSee(__('modules.status_attended'))->assertDontSee(__('modules.status_sent'))
            ->assertSee(__('trips.tourist_attended'))->assertSee(__('trips.attended_contact_agency'))
            ->assertDontSee(route('itinerarios.envio.destroy', 70), false)->assertDontSee('dialogo-retirar', false);
    }

    public function test_el_turista_ve_el_motivo_cuando_la_agencia_cancela(): void
    {
        $this->fakeServicios(['70' => $this->viaje(estado: 'cancelado', motivo: 'No hay cupos para esas fechas.')]);

        $this->actingAs($this->turista)->get(route('itinerarios.show', 70))->assertOk()
            ->assertSee(__('trips.cancelled_by_agency'))->assertSee('No hay cupos para esas fechas.')
            ->assertDontSee(route('itinerarios.envio.store', 70), false)
            ->assertSee('<dialog id="dialogo-eliminar" class="tc-dialog"', false)->assertSee(__('modules.delete_itinerary_title'))
            ->assertSee('<dialog id="dialogo-quitar-90" class="tc-dialog"', false)
            ->assertSee(__('modules.remove_visit_confirm', ['visit' => 'Mirador API', 'day' => 1]))->assertDontSee('confirm(', false);
    }

    public function test_el_mes_muestra_barras_por_semana_con_datos_del_turista_de_esta_base(): void
    {
        $this->fakeServicios(calendario: [$this->viaje(), $this->viaje(id: '72', inicio: '2026-12-30', fin: '2027-01-02', atendido: true)]);

        $respuesta = $this->actingAs($this->operador)->get(route('operador.calendario.index', ['fecha' => '2026-12-01']))->assertOk();

        $respuesta->assertSee('Lucía Ramos · Huaraz')->assertSee('grid-column: 2 / span 2;', false)
            ->assertSee('grid-column: 3 / span 4;', false)->assertSee(route('operador.calendario.show', 72), false)
            ->assertDontSee('filtro-destino', false);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::ITINERARY.'/api/empresa/itinerarios/calendario?desde=2026-11-30&hasta=2027-01-03');
        // Los datos del turista nunca viajan a itinerary-service.
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), self::ITINERARY) && str_contains($request->body(), 'lucia@example.test'));
    }

    public function test_la_semana_lista_las_visitas_y_el_administrador_filtra_por_destino_y_estado(): void
    {
        $this->fakeServicios(calendario: [$this->viaje(), $this->viaje(id: '72', destino: '8', atendido: true)]);

        $this->actingAs($this->administrador)->get(route('admin.calendario.index', ['vista' => 'semana', 'fecha' => '2026-12-23']))->assertOk()
            ->assertSee('Mirador API')->assertSee('09:00–13:00')->assertSee('filtro-destino', false);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::ITINERARY.'/api/empresa/itinerarios/calendario?desde=2026-12-21&hasta=2026-12-27&con_visitas=1');

        $this->get(route('admin.calendario.index', ['destino_id' => 8, 'fecha' => '2026-12-01']))->assertOk()
            ->assertSee(route('admin.calendario.show', 72), false)->assertDontSee(route('admin.calendario.show', 70), false);
        $this->get(route('admin.calendario.index', ['estado' => 'pendiente', 'fecha' => '2026-12-01']))->assertOk()
            ->assertSee(route('admin.calendario.show', 70), false)->assertDontSee(route('admin.calendario.show', 72), false);
    }

    public function test_el_detalle_muestra_el_contacto_y_whatsapp_y_un_viaje_ajeno_da_404(): void
    {
        $this->fakeServicios(['70' => $this->viaje()]);

        $this->actingAs($this->operador)->get(route('operador.calendario.show', 70))->assertOk()
            ->assertSee('lucia@example.test')->assertSee('https://wa.me/51987654321', false)
            ->assertSee(route('operador.calendario.atender', 70), false)
            ->assertSee('<dialog id="dialogo-cancelar" class="tc-dialog"', false)->assertDontSee('confirm(', false);
        $this->get(route('operador.calendario.show', 99))->assertNotFound();
    }

    public function test_atender_y_cancelar_avisan_al_turista_solo_al_cancelar(): void
    {
        Mail::fake();
        $this->fakeServicios(['70' => $this->viaje()], cancelado: $this->viaje(estado: 'cancelado', motivo: 'El tour no opera esos días.'));

        $this->actingAs($this->administrador)->patch(route('admin.calendario.atender', 70))->assertRedirect(route('admin.calendario.show', 70));
        $this->from(route('admin.calendario.show', 70))->patch(route('admin.calendario.cancelar', 70), ['motivo' => 'Corto'])
            ->assertRedirect(route('admin.calendario.show', 70))->assertSessionHasErrors('motivo');
        // Con el error, la ventana de cancelación se abre sola para corregir el motivo.
        $this->get(route('admin.calendario.show', 70))->assertSee("getElementById('dialogo-cancelar').showModal()", false);
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/cancelacion'));
        Mail::assertNothingSent();

        $this->patch(route('admin.calendario.cancelar', 70), ['motivo' => 'El tour no opera esos días.'])->assertRedirect(route('admin.calendario.show', 70));

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && str_ends_with($request->url(), '/api/empresa/itinerarios/70/atendido'));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && str_ends_with($request->url(), '/api/empresa/itinerarios/70/cancelacion')
            && $request['motivo'] === 'El tour no opera esos días.');
        Mail::assertSent(ViajeCancelado::class, fn (ViajeCancelado $correo): bool => $correo->hasTo('lucia@example.test')
            && $correo->motivo === 'El tour no opera esos días.' && $correo->empresa === 'Antonella');
    }

    public function test_cada_rol_entra_solo_a_su_calendario(): void
    {
        $this->actingAs($this->turista)->get(route('operador.calendario.index'))->assertForbidden();
        $this->actingAs($this->operador)->get(route('admin.calendario.index'))->assertForbidden();
        $this->actingAs($this->administrador)->get(route('operador.calendario.index'))->assertForbidden();
        $this->actingAs($this->usuario('proveedor', $this->antonella))->get(route('admin.calendario.index'))->assertForbidden();
    }

    public function test_el_panel_del_administrador_muestra_los_proximos_viajes(): void
    {
        $this->fakeServicios(calendario: [$this->viaje(inicio: '2026-12-16', fin: '2026-12-17')]);

        $this->actingAs($this->administrador)->get(route('dashboard'))->assertOk()
            ->assertSee(__('trips.upcoming'))->assertSee(__('trips.pending_attention').': 1');
        Http::assertSent(fn (Request $request): bool => $request->url() === self::ITINERARY.'/api/empresa/itinerarios/calendario?desde=2026-12-15&hasta=2026-12-21');
    }

    /**
     * @param  array<string, array>  $detalles  Itinerarios por id (para el turista y para el personal).
     * @param  list<array>  $calendario
     */
    private function fakeServicios(array $detalles = [], ?array $enviado = null, array $calendario = [], ?array $cancelado = null): void
    {
        Http::fake([
            self::ITINERARY.'/*' => function (Request $request) use ($detalles, $enviado, $calendario, $cancelado) {
                $ruta = parse_url($request->url(), PHP_URL_PATH);
                if (str_ends_with($ruta, '/calendario')) {
                    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $rango);
                    $enRango = array_filter($calendario, fn (array $viaje): bool => $viaje['envio']['fecha_inicio'] <= $rango['hasta'] && $viaje['envio']['fecha_fin'] >= $rango['desde']);

                    return Http::response(['data' => array_values($enRango), 'meta' => ['limite_alcanzado' => false]]);
                }
                if (str_ends_with($ruta, '/resumen')) {
                    return Http::response(['data' => ['total_itinerarios' => 0, 'itinerarios_recientes' => []]]);
                }
                if (preg_match('#/(\d+)/envio$#', $ruta, $coincidencia)) {
                    return $request->method() === 'DELETE' ? Http::response(['data' => $detalles[$coincidencia[1]]]) : Http::response(['data' => $enviado]);
                }
                if (str_ends_with($ruta, '/cancelacion')) {
                    return Http::response(['data' => $cancelado]);
                }
                if (preg_match('#/(\d+)(/atendido)?$#', $ruta, $coincidencia) && isset($detalles[$coincidencia[1]])) {
                    return Http::response(['data' => $detalles[$coincidencia[1]]]);
                }

                return Http::response(['message' => 'Recurso no encontrado.'], 404);
            },
            'https://catalogo.test/*' => fn (Request $request) => $this->catalogo($request),
        ]);
    }

    private function catalogo(Request $request): array
    {
        $url = urldecode($request->url());
        $filas = match (true) {
            str_contains($url, '/destino') => [
                ['id' => '7', 'nombre' => 'Huaraz', 'estado' => 'activo', 'organizacion_id' => (string) $this->antonella->id] + ($this->operadorDelDestino === null ? [] : ['operador_id' => $this->operadorDelDestino]),
                ['id' => '8', 'nombre' => 'Caraz', 'estado' => 'activo', 'organizacion_id' => (string) $this->antonella->id],
            ],
            str_contains($url, '/atractivo') => [['id' => '8', 'nombre' => 'Mirador API', 'estado' => 'activo']],
            default => [],
        };

        return ['data' => ['data' => $filas, 'current_page' => 1, 'last_page' => 1]];
    }

    private function viaje(string $id = '70', string $estado = 'confirmado', string|false|null $envio = 'si', string $inicio = '2026-12-22', string $fin = '2026-12-23', string $destino = '7', bool $atendido = false, ?string $motivo = null): array
    {
        return [
            'id' => $id, 'turista_id' => (string) $this->turista->id, 'organizacion_id' => (string) $this->antonella->id,
            'destino_id' => $destino, 'nombre' => 'Viaje a la sierra', 'descripcion' => null, 'dias' => 2, 'estado' => $estado,
            'presupuesto_total' => '300.00', 'created_at' => '2026-12-10T10:00:00Z',
            'envio' => $envio === null ? null : [
                'enviado_at' => '2026-12-15T14:00:00Z', 'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'contacto_telefono' => '987 654 321',
                'atendido_at' => $atendido ? '2026-12-15T16:00:00Z' : null, 'atendido_por' => $atendido ? (string) $this->operador->id : null,
                'motivo_cancelacion' => $motivo,
            ],
            'dias_itinerario' => [
                ['id' => '80', 'numero_dia' => 1, 'fecha' => $inicio, 'items' => [[
                    'id' => '90', 'entidad_tipo' => 'atractivo', 'entidad_id' => '8', 'hora_inicio' => '09:00:00', 'hora_fin' => '13:00:00', 'costo_estimado' => '35.00',
                ]]],
                ['id' => '81', 'numero_dia' => 2, 'fecha' => $fin, 'items' => []],
            ],
        ];
    }

    private function usuario(string $rol, ?Organizacion $empresa, array $datos = []): Usuario
    {
        return Usuario::create(UserFactory::new()->raw($datos + ['rol' => $rol, 'estado' => 'activo', 'organizacion_id' => $empresa?->id]));
    }
}
