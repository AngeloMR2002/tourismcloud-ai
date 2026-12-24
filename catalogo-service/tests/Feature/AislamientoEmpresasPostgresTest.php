<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\AislamientoPostgresTestCase;

/**
 * Casos de aislamiento escritos a mano (listados, creación cruzada, portal, moderación). El barrido de todas las
 * rutas está en BarridoAislamientoPostgresTest.
 */
class AislamientoEmpresasPostgresTest extends AislamientoPostgresTestCase
{
    public function test_el_operador_solo_ve_y_modifica_los_atractivos_de_su_empresa(): void
    {
        $this->enviar('GET', '/api/operador/atractivos')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', '11')->assertJsonPath('data.1.id', '12');

        $this->enviar('GET', '/api/operador/atractivos/21')->assertNotFound();
        $this->enviar('PATCH', '/api/operador/atractivos/21', ['nombre' => 'Ajeno'])->assertNotFound();
        $this->enviar('DELETE', '/api/operador/atractivos/21')->assertNotFound();
        $this->assertSame('Laguna de Huaraz', DB::table('atractivos')->where('id', 21)->value('nombre'));
        $this->assertNull(DB::table('atractivos')->where('id', 21)->value('deleted_at'));

        $this->enviar('GET', '/api/operador/atractivos', claims: ['org' => '2'])->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', '21');
    }

    public function test_las_rutas_y_actividades_de_otra_empresa_no_existen_para_el_operador(): void
    {
        $this->enviar('GET', '/api/operador/rutas')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', '13');
        $this->enviar('GET', '/api/operador/rutas/23')->assertNotFound();
        $this->enviar('DELETE', '/api/operador/rutas/23')->assertNotFound();
        $this->enviar('GET', '/api/operador/actividades')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', '15');
        $this->enviar('GET', '/api/operador/actividades/25')->assertNotFound();
        $this->assertSame(2, DB::table('rutas')->count());
    }

    public function test_no_se_crea_una_ruta_con_el_destino_ni_las_paradas_de_otra_empresa(): void
    {
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 2, 'nombre' => 'Cruzada', 'estado' => 'activo', 'paradas' => [21, 22]])
            ->assertUnprocessable()->assertJsonValidationErrors('destino_id');
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 1, 'nombre' => 'Mezclada', 'estado' => 'activo', 'paradas' => [11, 21]])
            ->assertUnprocessable()->assertJsonValidationErrors('paradas');

        $this->assertSame(2, DB::table('rutas')->count());
    }

    public function test_la_empresa_nunca_procede_del_cuerpo_de_la_peticion(): void
    {
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 1, 'nombre' => 'Propia', 'estado' => 'activo', 'paradas' => [11, 12], 'organizacion_id' => 2])
            ->assertUnprocessable();
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 1, 'nombre' => 'Propia', 'estado' => 'activo', 'paradas' => [11, 12]])
            ->assertCreated();

        $this->assertSame(1, DB::table('rutas')->where('nombre', 'Propia')->value('organizacion_id'));
    }

    public function test_el_proveedor_solo_ve_los_establecimientos_de_su_empresa(): void
    {
        $this->enviar('GET', '/api/proveedor/establecimientos', claims: ['sub' => '43', 'rol' => 'proveedor'])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', '14');
        $this->enviar('GET', '/api/proveedor/establecimientos/24', claims: ['sub' => '43', 'rol' => 'proveedor'])->assertNotFound();
    }

    public function test_los_paneles_exigen_una_cuenta_de_empresa(): void
    {
        $this->enviar('GET', '/api/operador/atractivos', claims: ['org' => null])
            ->assertForbidden()->assertJsonPath('error.codigo', 'empresa_requerida');
        $this->enviar('GET', '/api/proveedor/establecimientos', claims: ['sub' => '43', 'rol' => 'proveedor', 'org' => null])
            ->assertForbidden()->assertJsonPath('error.codigo', 'empresa_requerida');
    }

    public function test_el_administrador_de_empresa_gestiona_solo_sus_destinos(): void
    {
        $administrador = ['sub' => '7', 'rol' => 'administrador', 'org' => '2'];

        $this->enviar('GET', '/api/admin/destinos', claims: $administrador)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 2);
        $this->enviar('GET', '/api/admin/destinos/1', claims: $administrador)->assertNotFound();
        $this->enviar('PATCH', '/api/admin/destinos/1/estado', ['estado' => 'inactivo'], $administrador)->assertNotFound();
        $this->enviar('POST', '/api/admin/destinos', ['nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo', 'organizacion_id' => 1], $administrador)
            ->assertUnprocessable()->assertJsonValidationErrors('organizacion_id');
        $this->enviar('POST', '/api/admin/destinos', ['nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo'], $administrador)
            ->assertCreated()->assertJsonPath('data.organizacion_id', 2);
        $this->assertSame('activo', DB::table('destinos')->where('id', 1)->value('estado'));
    }

    public function test_el_administrador_de_plataforma_ve_todo_pero_no_crea_destinos_sin_empresa(): void
    {
        $plataforma = ['sub' => '1', 'rol' => 'administrador_plataforma', 'org' => null];

        $this->enviar('GET', '/api/admin/destinos', claims: $plataforma)->assertOk()->assertJsonCount(2, 'data');
        $this->enviar('POST', '/api/admin/destinos', ['nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo'], $plataforma)->assertForbidden();
        $this->enviar('PATCH', '/api/admin/destinos/1/estado', ['estado' => 'inactivo'], $plataforma)->assertForbidden();
        $this->assertSame(2, DB::table('destinos')->count());
        $this->assertSame(0, DB::table('destinos')->where('estado', 'inactivo')->count());
    }

    public function test_un_administrador_de_empresa_sin_empresa_y_otros_roles_no_gestionan_destinos(): void
    {
        $this->enviar('GET', '/api/admin/destinos', claims: ['sub' => '1', 'rol' => 'administrador', 'org' => null])
            ->assertForbidden()->assertJsonPath('error.codigo', 'empresa_requerida');
        $this->enviar('GET', '/api/admin/destinos', claims: ['sub' => '1', 'rol' => 'operador_turistico', 'org' => '1'])
            ->assertForbidden()->assertJsonPath('error.codigo', 'administrador_no_autorizado');
        $this->enviar('GET', '/api/admin/destinos', claims: ['sub' => '1', 'rol' => 'administrador_plataforma', 'org' => '1'])
            ->assertUnauthorized();
    }

    public function test_el_portal_publico_de_una_empresa_no_muestra_otra(): void
    {
        $ids = $this->getJson('/api/catalogo/atractivos?organizacion_id=2')->assertOk()->json('data.data.*.id');
        $this->assertEqualsCanonicalizing(['21', '22'], array_map('strval', $ids));
        $this->getJson('/api/catalogo/atractivos/11?organizacion_id=2')->assertNotFound();
        $this->getJson('/api/catalogo/destinos?organizacion_id=1')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/catalogo/atractivos')->assertOk()->assertJsonCount(4, 'data.data');
        $this->getJson('/api/catalogo/atractivos?organizacion_id=abc')->assertUnprocessable()->assertJsonValidationErrors('organizacion_id');
    }

    public function test_la_consulta_interna_filtra_por_empresa_y_la_informa(): void
    {
        $this->enviar('GET', '/api/consulta-catalogo/atractivo?organizacion_id=2', claims: ['rol' => 'turista', 'org' => null])->assertOk()
            ->assertJsonCount(2, 'data.data')->assertJsonPath('data.data.0.organizacion_id', '2');
        $this->enviar('GET', '/api/consulta-catalogo/atractivo')->assertOk()->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.organizacion_id', '1');
        $this->enviar('GET', '/api/consulta-catalogo/categoria?organizacion_id=2', claims: ['rol' => 'turista', 'org' => null])
            ->assertOk()->assertJsonCount(1, 'data.data');
    }

    public function test_los_destinos_asignados_salen_del_operador_firmado_y_de_su_empresa(): void
    {
        $ruta = '/api/consulta-catalogo/destino?asignados=1';

        $this->enviar('GET', $ruta)->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', '1')
            ->assertJsonPath('data.data.0.operador_id', '42');
        $this->enviar('GET', $ruta, claims: ['org' => '2'])->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', '2');
        $this->enviar('GET', $ruta, claims: ['sub' => '43'])->assertOk()->assertJsonCount(0, 'data.data');
        $this->enviar('GET', $ruta, claims: ['sub' => '42', 'rol' => 'administrador'])->assertOk()->assertJsonCount(0, 'data.data');
        $this->enviar('GET', '/api/consulta-catalogo/destino')->assertOk()->assertJsonCount(1, 'data.data');
    }

    public function test_el_administrador_de_una_empresa_solo_modera_resenas_de_sus_recursos(): void
    {
        $moderador = ['sub' => '7', 'rol' => 'administrador', 'org' => '2', 'accion' => 'valoraciones.eliminar_terceros'];

        $this->enviar('DELETE', '/api/moderacion/valoraciones/1', claims: $moderador)->assertNotFound();
        $this->enviar('DELETE', '/api/moderacion/valoraciones/2', claims: $moderador)->assertNoContent();

        $this->assertSame([1], DB::table('valoraciones')->pluck('id')->all());
    }
}
