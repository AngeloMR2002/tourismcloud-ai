<?php

namespace Tests\Feature;

use App\Modules\Preferencias\Models\PreferenciaTurista;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\PreferenciasPostgresTestCase;

class PreferenciasEscrituraPostgresTest extends PreferenciasPostgresTestCase
{
    public function test_el_turista_guarda_y_consulta_sus_categorias_y_puede_vaciar_la_seleccion(): void
    {
        Http::fake(['https://catalogo.test/*' => Http::response([
            'data' => ['current_page' => 1, 'last_page' => 1, 'data' => [['id' => '7', 'nombre' => 'Naturaleza']]],
        ])]);

        $creada = $this->enviar('PUT', self::PROPIA, $this->datos(['turista_id' => 99, 'categorias' => [7]]))
            ->assertCreated()->assertJsonPath('data.turista_id', '42')->assertJsonPath('data.presupuesto_max', '500.50')
            ->assertJsonPath('data.hora_inicio_preferida', '08:00')->assertJsonPath('data.categorias.0.id', '7')->json('data');
        $this->enviar('GET', self::PROPIA)->assertOk()->assertJsonPath('data.categorias.0.nombre', 'Naturaleza');

        Http::assertSent(function (Request $request): bool {
            $token = substr($request->header('Authorization')[0], strlen('Bearer '));
            $datos = JWT::decode($token, new Key($this->secretoCatalogo, 'HS256'));

            return $request->method() === 'GET'
                && $request->url() === 'https://catalogo.test'.$datos->target
                && $datos->target === '/api/consulta-catalogo/categoria?ids%5B0%5D=7'
                && $datos->aud === 'tourismcloud-catalogo'
                && $datos->sub === '42'
                && $datos->rol === 'turista'
                && $datos->body_sha256 === hash('sha256', $request->body());
        });

        $this->enviar('PUT', self::PROPIA, ['presupuesto_max' => 250, 'dias_disponibles' => 2])
            ->assertOk()->assertJsonPath('data.id', $creada['id'])
            ->assertJsonPath('data.created_at', $creada['created_at'])
            ->assertJsonPath('data.hora_inicio_preferida', null)
            ->assertJsonPath('data.categorias', []);

        $this->assertDatabaseCount('preferencias_turista', 1);
        $this->assertDatabaseCount('preferencia_categoria', 0);
    }

    public function test_el_administrador_reasigna_y_elimina_con_las_relaciones_locales(): void
    {
        $admin = ['rol' => 'administrador_plataforma'];
        $primera = $this->enviar('POST', self::ADMIN, $this->datos(['turista_id' => 42]), $admin)->assertCreated()->json('data.id');
        $segunda = $this->enviar('POST', self::ADMIN, $this->datos(['turista_id' => 43]), $admin)->assertCreated()->json('data.id');
        $this->enviar('POST', self::ADMIN, $this->datos(['turista_id' => 42, 'dias_disponibles' => 4]), $admin)
            ->assertOk()->assertJsonPath('data.id', $primera)->assertJsonPath('data.dias_disponibles', 4);

        $ruta = self::ADMIN.'/'.$primera;
        $this->enviar('PUT', $ruta, $this->datos(['turista_id' => 43]), $admin)
            ->assertConflict()->assertJsonPath('error.codigo', 'turista_ya_tiene_preferencia');
        $this->assertDatabaseHas('preferencias_turista', ['id' => $primera, 'turista_id' => 42]);
        $this->assertDatabaseHas('preferencias_turista', ['id' => $segunda, 'turista_id' => 43]);

        $this->enviar('PUT', $ruta, $this->datos(['turista_id' => 44]), $admin)
            ->assertOk()->assertJsonPath('data.turista_id', '44');
        DB::table('preferencia_categoria')->insert(['preferencia_id' => $primera, 'categoria_id' => 7]);
        $viaje = DB::table('itinerarios')->insertGetId([
            'turista_id' => 44, 'destino_id' => 1, 'preferencia_id' => $primera, 'nombre' => 'Viaje', 'dias' => 1,
        ]);

        $this->enviar('DELETE', $ruta, afirmacion: $admin)->assertNoContent();
        $this->enviar('DELETE', $ruta, afirmacion: $admin)->assertNotFound();
        $this->assertDatabaseMissing('preferencia_categoria', ['preferencia_id' => $primera]);
        $this->assertDatabaseHas('itinerarios', ['id' => $viaje, 'preferencia_id' => null]);
    }

    public function test_el_administrador_de_una_empresa_solo_gestiona_preferencias_de_quienes_planificaron_con_ella(): void
    {
        $propia = PreferenciaTurista::create($this->datos(['turista_id' => 42]))->id;
        $ajena = PreferenciaTurista::create($this->datos(['turista_id' => 43]))->id;
        DB::table('itinerarios')->insert([
            ['turista_id' => 42, 'organizacion_id' => 2, 'destino_id' => 1, 'preferencia_id' => $propia, 'nombre' => 'Viaje', 'dias' => 1],
            ['turista_id' => 43, 'organizacion_id' => 1, 'destino_id' => 1, 'preferencia_id' => $ajena, 'nombre' => 'Viaje', 'dias' => 1],
        ]);
        $admin = ['rol' => 'administrador', 'org' => '2'];

        $this->enviar('GET', self::ADMIN, afirmacion: $admin)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $propia);
        $this->enviar('GET', self::ADMIN.'/'.$ajena, afirmacion: $admin)->assertNotFound();
        $this->enviar('PUT', self::ADMIN.'/'.$ajena, $this->datos(['turista_id' => 43]), $admin)->assertNotFound();
        $this->enviar('DELETE', self::ADMIN.'/'.$ajena, afirmacion: $admin)->assertNotFound();
        $this->enviar('POST', self::ADMIN, $this->datos(['turista_id' => 44]), $admin)->assertForbidden();

        $this->assertDatabaseHas('preferencias_turista', ['id' => $ajena, 'turista_id' => 43]);
        $this->assertDatabaseMissing('preferencias_turista', ['turista_id' => 44]);
    }

    public function test_el_personal_sin_empresa_y_la_plataforma_con_empresa_no_son_identidades_validas(): void
    {
        $this->enviar('GET', self::ADMIN, afirmacion: ['rol' => 'administrador'])
            ->assertForbidden()->assertJsonPath('error.codigo', 'empresa_requerida');
        $this->enviar('GET', self::ADMIN, afirmacion: ['rol' => 'administrador_plataforma', 'org' => '1'])
            ->assertUnauthorized();
    }

    public function test_rechaza_campos_invalidos_antes_de_consultar_catalogo(): void
    {
        $this->enviar('PUT', self::PROPIA, $this->datos([
            'presupuesto_max' => '100000000.125',
            'dias_disponibles' => 0,
            'hora_fin_preferida' => '07:00',
            'categorias' => [7, '7'],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'presupuesto_max', 'dias_disponibles', 'hora_fin_preferida', 'categorias.0', 'categorias.1',
        ]);

        $this->assertDatabaseCount('preferencias_turista', 0);
        Http::assertNothingSent();
    }

    public function test_una_categoria_inexistente_o_una_caida_del_catalogo_preservan_la_preferencia(): void
    {
        Http::fake([
            'https://catalogo.test/*' => Http::sequence()
                ->push(['data' => ['current_page' => 1, 'last_page' => 1, 'data' => []]])
                ->pushStatus(503)
                // Caída sostenida: la consulta se reintenta y sigue recibiendo 503.
                ->whenEmpty(Http::response([], 503)),
        ]);

        $id = $this->enviar('PUT', self::PROPIA, $this->datos())->assertCreated()->json('data.id');
        DB::table('preferencia_categoria')->insert(['preferencia_id' => $id, 'categoria_id' => 7]);

        $datos = $this->datos(['presupuesto_max' => 900, 'categorias' => [999]]);
        $this->enviar('PUT', self::PROPIA, $datos)->assertUnprocessable()->assertJsonValidationErrors('categorias');
        $this->enviar('PUT', self::PROPIA, $datos)->assertServiceUnavailable()
            ->assertJsonPath('error.codigo', 'catalogo_no_disponible');

        $this->assertDatabaseHas('preferencias_turista', ['id' => $id, 'presupuesto_max' => '500.50']);
        $this->assertDatabaseHas('preferencia_categoria', ['preferencia_id' => $id, 'categoria_id' => 7]);
    }
}
