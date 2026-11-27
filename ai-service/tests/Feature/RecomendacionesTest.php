<?php

namespace Tests\Feature;

use Tests\TestCase;

class RecomendacionesTest extends TestCase
{
    public function test_agrupa_filtra_y_ordena_por_intereses_presupuesto_nombre_e_id(): void
    {
        $candidato = fn (string $id, string $nombre, int $costo, array $categorias = []): array => compact('id', 'nombre', 'costo', 'categorias');
        $naturaleza = ['id' => '1', 'nombre' => 'Naturaleza'];
        $cultura = ['id' => '2', 'nombre' => 'Cultura'];
        $atractivos = [
            $candidato('10', 'Reserva', 20, [$naturaleza]),
            $candidato('2', 'Reserva', 20, [$naturaleza]),
            $candidato('3', 'Caro', 101),
            $candidato('4', 'Doble', 120, [$naturaleza, $cultura]),
            $candidato('5', 'Fuera', 150, [$naturaleza]),
            $candidato('6', 'Economico', 100),
            $candidato('7', 'Alternativa', 90),
            $candidato('8', 'Ultimo', 80),
            $candidato('9', 'Bosque', 10, [$naturaleza]),
        ];

        $this->enviarFirmado('POST', '/api/ia/recomendaciones', [
            'categorias' => ['1', '2'],
            'presupuesto' => 100,
            'atractivos' => $atractivos,
            'actividades' => [$candidato('2', 'Paseo', 50)],
        ])->assertOk()->assertExactJson(['data' => [
            'atractivos' => [
                ['id' => '4', 'intereses' => ['Naturaleza', 'Cultura'], 'dentroPresupuesto' => false],
                ['id' => '9', 'intereses' => ['Naturaleza'], 'dentroPresupuesto' => true],
                ['id' => '2', 'intereses' => ['Naturaleza'], 'dentroPresupuesto' => true],
                ['id' => '10', 'intereses' => ['Naturaleza'], 'dentroPresupuesto' => true],
                ['id' => '5', 'intereses' => ['Naturaleza'], 'dentroPresupuesto' => false],
                ['id' => '7', 'intereses' => [], 'dentroPresupuesto' => true],
            ],
            'actividades' => [['id' => '2', 'intereses' => [], 'dentroPresupuesto' => true]],
        ]]);
    }

    public function test_exige_una_identidad_firmada_de_turista(): void
    {
        $datos = ['categorias' => [], 'presupuesto' => null, 'atractivos' => [], 'actividades' => []];

        $this->postJson('/api/ia/recomendaciones', $datos)->assertUnauthorized();
        $this->enviarFirmado('POST', '/api/ia/recomendaciones', $datos, ['rol' => 'proveedor'])->assertForbidden();
    }

    public function test_sin_categorias_ni_presupuesto_devuelve_listas_vacias(): void
    {
        $this->enviarFirmado('POST', '/api/ia/recomendaciones', [
            'categorias' => [],
            'presupuesto' => null,
            'atractivos' => [['id' => '1', 'nombre' => 'Reserva', 'costo' => 0, 'categorias' => []]],
            'actividades' => [],
        ])->assertOk()->assertExactJson(['data' => ['atractivos' => [], 'actividades' => []]]);
    }
}
