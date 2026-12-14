<?php

namespace Tests\Feature;

use App\Modules\Preferencias\Models\PreferenciaTurista;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\PreferenciasPostgresTestCase;

class PreferenciasConsultasPostgresTest extends PreferenciasPostgresTestCase
{
    public function test_el_turista_solo_consulta_su_propia_preferencia(): void
    {
        $ajena = PreferenciaTurista::create($this->datos(['turista_id' => 43]));

        $this->enviar('GET', self::PROPIA)->assertOk()->assertExactJson(['data' => null]);
        $this->enviar('GET', self::ADMIN.'/'.$ajena->id)->assertForbidden();
        $this->enviar('GET', self::ADMIN.'/'.$ajena->id, afirmacion: ['rol' => 'administrador_plataforma'])
            ->assertOk()->assertJsonPath('data.turista_id', '43');
        $this->enviar('GET', self::ADMIN, afirmacion: ['rol' => 'administrador_plataforma'])
            ->assertOk()->assertJsonCount(1, 'data');
        $this->enviar('GET', self::ADMIN.'/999', afirmacion: ['rol' => 'administrador_plataforma'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_el_contexto_devuelve_reglas_y_solo_las_preferencias_del_turista_autenticado(): void
    {
        $ruta = '/api/turista/contexto-generacion';
        PreferenciaTurista::create($this->datos(['turista_id' => 43]));

        $this->enviar('GET', $ruta, afirmacion: ['rol' => 'proveedor'])->assertForbidden();
        $this->enviar('GET', $ruta)->assertOk()
            ->assertJsonPath('data.preferencias', null)
            ->assertJsonPath('data.reglas_composicion.jornada_predeterminada.inicio', '09:00')
            ->assertJsonPath('data.reglas_composicion.tipos_candidatos.0', 'atractivo');

        PreferenciaTurista::create($this->datos(['turista_id' => 42]));
        $this->enviar('GET', $ruta)->assertOk()->assertJsonPath('data.preferencias.turista_id', '42');
    }

    public function test_el_proveedor_recibe_solo_las_tendencias_de_las_diez_mas_recientes_de_su_empresa(): void
    {
        $proveedor = ['rol' => 'proveedor', 'org' => '1'];
        $this->enviar('GET', self::RECIENTES)->assertForbidden();
        $this->enviar('GET', self::RECIENTES, afirmacion: ['rol' => 'proveedor'])->assertForbidden();
        $this->enviar('GET', self::RECIENTES, afirmacion: $proveedor)
            ->assertOk()->assertExactJson(['data' => ['total' => 0, 'presupuestos' => [], 'duraciones' => [], 'categorias' => []]]);

        // Los turistas 1 a 11 planificaron con la empresa 1; los 12 y 13, con otra empresa o sin itinerario.
        foreach (range(1, 13) as $id) {
            $preferencia = PreferenciaTurista::create($this->datos([
                'turista_id' => $id,
                'presupuesto_max' => $id,
                'dias_disponibles' => $id === 1 ? 9 : 3,
                'hora_inicio_preferida' => '08:00',
            ]));
            $preferencia->forceFill(['created_at' => $id > 11 ? '2026-02-01 00:00:00' : '2026-01-01 00:00:00'])->save();
            DB::table('preferencia_categoria')->insert(['preferencia_id' => $preferencia->id, 'categoria_id' => 7]);
            if ($id <= 12) {
                DB::table('itinerarios')->insert([
                    'turista_id' => $id, 'organizacion_id' => $id === 12 ? 2 : 1, 'destino_id' => 7,
                    'preferencia_id' => $preferencia->id, 'nombre' => 'Plan', 'dias' => 1,
                ]);
            }
        }

        Http::fake(['https://catalogo.test/*' => Http::response([
            'data' => ['current_page' => 1, 'last_page' => 1, 'data' => [['id' => '7', 'nombre' => 'Naturaleza']]],
        ])]);

        $datos = $this->enviar('GET', self::RECIENTES, afirmacion: $proveedor)->assertOk()
            ->assertJsonPath('data.total', 10)
            ->assertJsonPath('data.duraciones', [['dias' => 3, 'cantidad' => 10]])
            ->assertJsonPath('data.categorias', [['nombre' => 'Naturaleza', 'cantidad' => 10]])
            ->assertJsonPath('data.presupuestos.0.max', '11.00')
            ->assertJsonPath('data.presupuestos.9.max', '2.00')
            ->json('data');

        self::assertSame(['total', 'presupuestos', 'duraciones', 'categorias'], array_keys($datos));
        self::assertSame(['max', 'fecha'], array_keys($datos['presupuestos'][0]));
        Http::assertSentCount(1);
    }

    public function test_rechaza_identidades_ausentes_invalidas_reutilizadas_y_usuarios_inactivos(): void
    {
        $this->getJson(self::PROPIA)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        foreach ([
            ['aud' => 'tourismcloud-catalogo'],
            ['exp' => time() - 10],
            ['target' => '/api/otro-recurso'],
            ['body_sha256' => hash('sha256', 'otro cuerpo')],
            ['org' => 5],
            ['org' => '-1'],
        ] as $afirmacion) {
            $this->enviar('GET', self::PROPIA, afirmacion: $afirmacion)->assertUnauthorized();
        }

        $this->enviar('GET', self::PROPIA, afirmacion: ['estado' => 'inactivo'])->assertForbidden();
        $afirmacion = ['jti' => bin2hex(random_bytes(16))];
        $this->enviar('GET', self::PROPIA, afirmacion: $afirmacion)->assertOk();
        $this->enviar('GET', self::PROPIA, afirmacion: $afirmacion)->assertUnauthorized();
    }
}
