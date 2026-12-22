<?php

namespace Tests\Feature;

use App\Modules\GeneracionItinerarios\Http\Requests\GenerarItinerarioRequest;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GenerarItinerarioRequestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::post('/prueba-validacion-itinerario', fn (GenerarItinerarioRequest $solicitud) => $solicitud->validated());
    }

    public function test_acepta_los_extremos_del_rango_y_respeta_las_opciones_explicitas(): void
    {
        $datos = ['destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10'];
        $this->postJson('/prueba-validacion-itinerario', $datos)->assertOk()->assertExactJson($datos);

        $datos = array_replace($datos, [
            'fecha_fin' => '2027-02-07',
            'categorias_interes' => [],
        ]);
        $this->postJson('/prueba-validacion-itinerario', $datos)->assertOk()->assertExactJson($datos);
    }

    public function test_devuelve_errores_de_fecha_y_de_campos_opcionales(): void
    {
        $datos = [
            'destino_id' => true,
            'fecha_inicio' => '2026-12-10',
            'fecha_fin' => '2026-12-09',
            'presupuesto_maximo' => 120,
            'categorias_interes' => [2, 2],
            'jornada_preferida' => 'manana',
            'max_visitas_por_dia' => 3,
            'indicaciones' => 'Visitar un museo.',
        ];

        $this->postJson('/prueba-validacion-itinerario', $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destino_id', 'fecha_fin', 'presupuesto_maximo', 'categorias_interes.1', 'jornada_preferida', 'max_visitas_por_dia'])
            ->assertJsonPath('errors.fecha_fin.0', 'La fecha de finalización debe ser igual o posterior a la fecha de inicio.');

        $this->postJson('/prueba-validacion-itinerario', ['destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2027-02-08'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.fecha_fin.0', 'El viaje puede abarcar como máximo 60 días, incluyendo las fechas de inicio y finalización.');

        $this->postJson('/prueba-validacion-itinerario', ['destino_id' => 4, 'fecha_inicio' => '2026-02-30', 'fecha_fin' => '2026-03-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_inicio'])
            ->assertJsonMissingValidationErrors(['fecha_fin']);
    }
}
