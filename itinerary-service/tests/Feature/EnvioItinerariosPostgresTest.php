<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\ItineraryPostgresTestCase;

/**
 * Envío de itinerarios a la empresa y calendario del personal.
 *
 * Catálogo simulado: destinos 1 y 3 de la empresa 1 (el operador 50 tiene asignado solo el 1) y destino 2 de la
 * empresa 2. Fechas relativas al día de hoy en Perú.
 */
class EnvioItinerariosPostgresTest extends ItineraryPostgresTestCase
{
    private const string RUTA = '/api/turista/itinerarios';

    private const string EMPRESA = '/api/empresa/itinerarios';

    private const array ADMINISTRADOR = ['sub' => '60', 'rol' => 'administrador', 'org' => '1'];

    private const array OPERADOR = ['sub' => '50', 'rol' => 'operador_turistico', 'org' => '1'];

    private CarbonImmutable $hoy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hoy = CarbonImmutable::now('America/Lima')->startOfDay();
        $destinos = [
            '1' => ['id' => '1', 'nombre' => 'Chimbote', 'estado' => 'activo', 'organizacion_id' => '1'],
            '2' => ['id' => '2', 'nombre' => 'Caraz', 'estado' => 'activo', 'organizacion_id' => '2'],
            '3' => ['id' => '3', 'nombre' => 'Casma', 'estado' => 'activo', 'organizacion_id' => '1'],
            '4' => ['id' => '4', 'nombre' => 'Huarmey', 'estado' => 'inactivo', 'organizacion_id' => '1'],
        ];
        Http::fake(function (Request $peticion) use ($destinos) {
            parse_str((string) parse_url($peticion->url(), PHP_URL_QUERY), $filtros);
            $filas = match (true) {
                isset($filtros['asignados']) => [$destinos['1']],
                isset($filtros['ids']) => array_values(array_intersect_key($destinos, array_flip($filtros['ids']))),
                default => [],
            };

            return Http::response(['data' => ['data' => $filas, 'current_page' => 1, 'last_page' => 1]]);
        });
    }

    public function test_el_turista_envia_su_itinerario_y_queda_bloqueado_hasta_retirarlo(): void
    {
        $id = $this->itinerario(destino: 1, inicio: $this->hoy->addDays(5), dias: 2);

        $this->enviar('POST', self::RUTA."/{$id}/envio", ['contacto_telefono' => '+51  943 123 456'])->assertOk()
            ->assertJsonPath('data.estado', 'confirmado')
            ->assertJsonPath('data.envio.fecha_inicio', $this->hoy->addDays(5)->toDateString())
            ->assertJsonPath('data.envio.fecha_fin', $this->hoy->addDays(6)->toDateString())
            ->assertJsonPath('data.envio.contacto_telefono', '+51 943 123 456');
        $this->enviar('POST', self::RUTA."/{$id}/envio", ['contacto_telefono' => null])->assertOk()
            ->assertJsonPath('data.envio.contacto_telefono', '+51 943 123 456');

        $dia = DB::table('itinerario_dias')->where('itinerario_id', $id)->value('id');
        $this->enviar('POST', self::RUTA."/{$id}/items", ['itinerario_dia_id' => $dia, 'entidad_tipo' => 'atractivo', 'entidad_id' => 11,
            'hora_inicio' => '15:00', 'hora_fin' => '16:00'])->assertUnprocessable();
        $this->enviar('DELETE', self::RUTA."/{$id}")->assertUnprocessable()->assertJsonValidationErrors('itinerario');
        $this->enviar('GET', self::RUTA.'/agenda')->assertOk()->assertJsonPath('total_programados', 1);

        $this->enviar('DELETE', self::RUTA."/{$id}/envio")->assertOk()
            ->assertJsonPath('data.estado', 'guardado')->assertJsonPath('data.envio', null);
        $this->enviar('DELETE', self::RUTA."/{$id}")->assertNoContent();
    }

    public function test_solo_se_envian_viajes_con_fecha_futura_visitas_y_destino_activo(): void
    {
        $sinFecha = $this->itinerario(destino: 1, inicio: null);
        $pasado = $this->itinerario(destino: 1, inicio: $this->hoy->subDay());
        $sinVisitas = $this->itinerario(destino: 1, inicio: $this->hoy->addDay(), conVisitas: false);
        $inactivo = $this->itinerario(destino: 4, inicio: $this->hoy->addDay());
        $hoy = $this->itinerario(destino: 1, inicio: $this->hoy);

        foreach ([[$sinFecha, 'fecha_inicio'], [$pasado, 'fecha_inicio'], [$sinVisitas, 'itinerario'], [$inactivo, 'destino_id']] as [$id, $campo]) {
            $this->enviar('POST', self::RUTA."/{$id}/envio", ['contacto_telefono' => null])->assertUnprocessable()->assertJsonValidationErrors($campo);
        }
        $this->enviar('POST', self::RUTA."/{$hoy}/envio", ['contacto_telefono' => 'llámame'])->assertUnprocessable()->assertJsonValidationErrors('contacto_telefono');
        $this->assertSame(0, DB::table('itinerarios')->where('estado', 'confirmado')->count());

        // Un viaje que empieza hoy se envía, pero ya no se puede retirar.
        $this->enviar('POST', self::RUTA."/{$hoy}/envio", ['contacto_telefono' => null])->assertOk();
        $this->enviar('DELETE', self::RUTA."/{$hoy}/envio")->assertUnprocessable()->assertJsonValidationErrors('itinerario');
    }

    public function test_el_administrador_ve_toda_su_empresa_y_el_operador_solo_sus_destinos(): void
    {
        $asignado = $this->enviado(destino: 1, inicio: $this->hoy->addDays(3), dias: 3);
        $otroDestino = $this->enviado(destino: 3, inicio: $this->hoy->addDays(4));
        $otraEmpresa = $this->enviado(destino: 2, inicio: $this->hoy->addDays(3), empresa: 2);
        $sinEnviar = $this->itinerario(destino: 1, inicio: $this->hoy->addDays(3));
        $rango = '?desde='.$this->hoy->toDateString().'&hasta='.$this->hoy->addDays(41)->toDateString();

        $administrador = $this->enviar('GET', self::EMPRESA.'/calendario'.$rango, afirmacion: self::ADMINISTRADOR)->assertOk();
        $this->assertSame([(string) $asignado, (string) $otroDestino], $administrador->json('data.*.id'));
        $this->assertFalse($administrador->json('meta.limite_alcanzado'));
        $operador = $this->enviar('GET', self::EMPRESA.'/calendario'.$rango, afirmacion: self::OPERADOR)->assertOk();
        $this->assertSame([(string) $asignado], $operador->json('data.*.id'));

        $this->enviar('GET', self::EMPRESA."/{$otroDestino}", afirmacion: self::OPERADOR)->assertNotFound();
        $this->enviar('GET', self::EMPRESA."/{$otraEmpresa}", afirmacion: self::ADMINISTRADOR)->assertNotFound();
        $this->enviar('GET', self::EMPRESA."/{$sinEnviar}", afirmacion: self::ADMINISTRADOR)->assertNotFound();
        $this->enviar('GET', self::EMPRESA."/{$asignado}", afirmacion: self::OPERADOR)->assertOk()
            ->assertJsonPath('data.envio.contacto_telefono', '943123456')
            ->assertJsonCount(3, 'data.dias_itinerario');
        $this->enviar('GET', self::EMPRESA.'/calendario'.$rango, afirmacion: ['rol' => 'turista', 'org' => null])->assertForbidden();
        $this->enviar('GET', self::EMPRESA.'/calendario'.$rango, afirmacion: ['rol' => 'administrador', 'org' => null])->assertForbidden();
    }

    public function test_el_calendario_incluye_los_viajes_que_cruzan_el_rango_y_limita_su_tamano(): void
    {
        $cruza = $this->enviado(destino: 1, inicio: $this->hoy->addDays(9), dias: 3);
        $this->enviado(destino: 1, inicio: $this->hoy->addDays(20));
        $desde = $this->hoy->addDays(10)->toDateString();
        $hasta = $this->hoy->addDays(16)->toDateString();

        $this->enviar('GET', self::EMPRESA."/calendario?desde={$desde}&hasta={$hasta}&con_visitas=1", afirmacion: self::ADMINISTRADOR)->assertOk()
            ->assertJsonPath('data.0.id', (string) $cruza)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.dias_itinerario.0.items.0.entidad_tipo', 'atractivo');

        $this->enviar('GET', self::EMPRESA."/calendario?desde={$desde}&hasta=".$this->hoy->addDays(52)->toDateString(), afirmacion: self::ADMINISTRADOR)
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->enviar('GET', self::EMPRESA."/calendario?desde={$desde}&hasta=".$this->hoy->addDays(17)->toDateString().'&con_visitas=1', afirmacion: self::ADMINISTRADOR)
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
        $this->enviar('GET', self::EMPRESA."/calendario?desde={$hasta}&hasta={$desde}", afirmacion: self::ADMINISTRADOR)
            ->assertUnprocessable()->assertJsonValidationErrors('hasta');
    }

    public function test_la_empresa_atiende_o_cancela_con_motivo_y_el_turista_lo_ve(): void
    {
        $atendido = $this->enviado(destino: 1, inicio: $this->hoy->addDays(3));
        $cancelado = $this->enviado(destino: 1, inicio: $this->hoy->addDays(5));

        $this->enviar('PATCH', self::EMPRESA."/{$atendido}/atendido", afirmacion: self::OPERADOR)->assertOk()
            ->assertJsonPath('data.envio.atendido_por', '50');
        $this->enviar('PATCH', self::EMPRESA."/{$atendido}/atendido", afirmacion: self::ADMINISTRADOR)->assertOk()
            ->assertJsonPath('data.envio.atendido_por', '50');

        // Una vez atendido, el turista ya no puede retirarlo: debe coordinar con la agencia.
        $this->enviar('DELETE', self::RUTA."/{$atendido}/envio")->assertUnprocessable()->assertJsonValidationErrors('itinerario');
        $this->assertDatabaseHas('itinerarios', ['id' => $atendido, 'estado' => 'confirmado', 'atendido_por' => '50']);

        $this->enviar('PATCH', self::EMPRESA."/{$cancelado}/cancelacion", ['motivo' => 'Corto'], self::ADMINISTRADOR)
            ->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->enviar('PATCH', self::EMPRESA."/{$cancelado}/cancelacion", ['motivo' => 'La embarcación no zarpa esa fecha.'], self::ADMINISTRADOR)
            ->assertOk()->assertJsonPath('data.estado', 'cancelado');
        $this->enviar('PATCH', self::EMPRESA."/{$cancelado}/cancelacion", ['motivo' => 'Segundo intento de cancelación.'], self::ADMINISTRADOR)
            ->assertUnprocessable();
        $this->enviar('PATCH', self::EMPRESA."/{$cancelado}/atendido", afirmacion: self::ADMINISTRADOR)->assertUnprocessable();

        $this->enviar('GET', self::RUTA."/{$cancelado}")->assertOk()
            ->assertJsonPath('data.envio.motivo_cancelacion', 'La embarcación no zarpa esa fecha.');
        $this->enviar('DELETE', self::RUTA."/{$cancelado}/envio")->assertUnprocessable();
        $this->enviar('DELETE', self::RUTA."/{$cancelado}")->assertNoContent();
    }

    private function enviado(int $destino, CarbonImmutable $inicio, int $dias = 1, int $empresa = 1): int
    {
        $id = $this->itinerario($destino, $inicio, $dias, empresa: $empresa);
        DB::table('itinerarios')->where('id', $id)->update([
            'estado' => 'confirmado', 'enviado_at' => now(), 'contacto_telefono' => '943123456',
            'fecha_inicio' => $inicio->toDateString(), 'fecha_fin' => $inicio->addDays($dias - 1)->toDateString(),
        ]);

        return $id;
    }

    private function itinerario(int $destino, ?CarbonImmutable $inicio, int $dias = 1, bool $conVisitas = true, int $empresa = 1): int
    {
        $id = DB::table('itinerarios')->insertGetId(['turista_id' => 42, 'organizacion_id' => $empresa, 'destino_id' => $destino,
            'nombre' => 'Viaje de prueba', 'dias' => $dias, 'estado' => 'guardado']);
        for ($numero = 1; $numero <= $dias; $numero++) {
            $dia = DB::table('itinerario_dias')->insertGetId(['itinerario_id' => $id, 'numero_dia' => $numero,
                'fecha' => $inicio?->addDays($numero - 1)->toDateString()]);
            if ($conVisitas) {
                DB::table('itinerario_items')->insert(['itinerario_dia_id' => $dia, 'entidad_tipo' => 'atractivo', 'entidad_id' => 11,
                    'hora_inicio' => '09:00', 'hora_fin' => '10:00', 'orden' => 1]);
            }
        }

        return $id;
    }
}
