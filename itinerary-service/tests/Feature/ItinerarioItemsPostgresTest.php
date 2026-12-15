<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\ItineraryPostgresTestCase;

class ItinerarioItemsPostgresTest extends ItineraryPostgresTestCase
{
    public function test_valida_horario_presupuesto_y_pertenencia_y_reordena_al_mover_o_eliminar(): void
    {
        [$id, $dia] = $this->itinerario();
        [$otro, $diaAjeno] = $this->itinerario();
        $segundoDia = DB::table('itinerario_dias')->insertGetId(['itinerario_id' => $id, 'numero_dia' => 2]);
        Http::fake(['https://catalogo.test/*' => Http::response(['data' => [
            'current_page' => 1, 'last_page' => 1, 'data' => [[
                'id' => '8', 'nombre' => 'Museo', 'estado' => 'activo', 'destino_id' => '7', 'costo_entrada' => '12.50',
                'horarios' => ['lunes' => ['abre' => '09:00', 'cierra' => '17:00']],
            ]],
        ]])]);
        $ruta = '/api/turista/itinerarios/'.$id;
        $datos = ['itinerario_dia_id' => $dia, 'entidad_tipo' => 'atractivo', 'entidad_id' => '8',
            'hora_inicio' => '10:00', 'hora_fin' => '11:00', 'costo_estimado' => '0.01'];

        $this->enviar('POST', $ruta.'/items', array_replace($datos, ['itinerario_dia_id' => $diaAjeno]))
            ->assertUnprocessable()->assertJsonValidationErrors('itinerario_dia_id');
        $this->enviar('POST', $ruta.'/items', array_replace($datos, ['hora_inicio' => '08:00']))
            ->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
        $primera = $this->enviar('POST', $ruta.'/items', $datos)
            ->assertCreated()->assertJsonPath('data.costo_estimado', '12.50')->json('data.id');
        $this->enviar('POST', $ruta.'/items', $datos)->assertUnprocessable()->assertJsonValidationErrors('hora_inicio');
        $segunda = $this->enviar('POST', $ruta.'/items', array_replace($datos, ['hora_inicio' => '09:00', 'hora_fin' => '10:00']))
            ->assertCreated()->assertJsonPath('data.orden', 1)->json('data.id');
        $this->enviar('POST', $ruta.'/items', array_replace($datos, ['hora_inicio' => '11:00', 'hora_fin' => '12:00']))
            ->assertUnprocessable()->assertJsonValidationErrors('costo_estimado');

        $this->enviar('PUT', $ruta.'/items/'.$segunda, array_replace($datos, ['itinerario_dia_id' => $segundoDia, 'entidad_id' => '999']))
            ->assertOk()->assertJsonPath('data.entidad_id', '8')->assertJsonPath('data.itinerario_dia_id', (string) $segundoDia);
        $this->assertDatabaseHas('itinerario_items', ['id' => $primera, 'orden' => 1]);
        // Un ítem de otro itinerario responde igual que uno inexistente.
        $this->enviar('DELETE', '/api/turista/itinerarios/'.$otro.'/items/'.$primera)->assertNotFound();
        DB::table('itinerarios')->where('id', $id)->update(['estado' => 'finalizado']);
        $this->enviar('POST', $ruta.'/items', $datos)->assertUnprocessable()->assertJsonValidationErrors('itinerario');
        $this->enviar('DELETE', $ruta.'/items/'.$primera)->assertNoContent();
        $this->enviar('DELETE', $ruta)->assertNoContent();
        $this->assertDatabaseMissing('itinerario_dias', ['itinerario_id' => $id]);
        $this->assertDatabaseCount('itinerario_items', 0);
    }

    public function test_la_segunda_escritura_espera_y_valida_con_la_visita_confirmada(): void
    {
        [$id, $dia] = $this->itinerario('15.00');
        $conexion = DB::connection();
        $pid = $conexion->selectOne('SELECT pg_backend_pid() AS pid')->pid;
        $prefix = 'itinerary-concurrency-'.bin2hex(random_bytes(6));
        $proceso = new Process([PHP_BINARY, 'tests/Support/EscribirVisitaConcurrente.php'], base_path(), timeout: 15);
        $proceso->setInput(json_encode([
            'conexion' => config('database.connections.pgsql'), 'nombre' => $prefix, 'itinerario' => $id, 'dia' => $dia,
        ], JSON_THROW_ON_ERROR));

        $conexion->beginTransaction();
        try {
            $conexion->table('itinerarios')->where('id', $id)->lockForUpdate()->first();
            $conexion->table('itinerario_items')->insert([
                'itinerario_dia_id' => $dia, 'entidad_tipo' => 'establecimiento', 'entidad_id' => 8,
                'hora_inicio' => '10:00', 'hora_fin' => '11:00', 'orden' => 1, 'costo_estimado' => '10.00',
            ]);
            $proceso->start();

            $limite = microtime(true) + 8;
            do {
                usleep(25000);
                $conexion->selectOne('SELECT pg_stat_clear_snapshot()');
                $bloqueado = $conexion->selectOne(
                    'SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = ? AND ?::integer = ANY(pg_blocking_pids(pid))) AS bloqueado',
                    [$prefix, $pid],
                )->bloqueado;
            } while (! $bloqueado && $proceso->isRunning() && microtime(true) < $limite);

            self::assertTrue($bloqueado, 'La segunda escritura debe esperar el bloqueo del itinerario. '.$proceso->getErrorOutput());
            $conexion->commit();
            self::assertSame(0, $proceso->wait(), $proceso->getErrorOutput());
            $errores = json_decode($proceso->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('hora_inicio', $errores);
            self::assertArrayHasKey('costo_estimado', $errores);
            $this->assertDatabaseCount('itinerario_items', 1);
        } finally {
            if ($conexion->transactionLevel() > 0) {
                $conexion->rollBack();
            }
            $proceso->stop(1);
        }
    }

    private function itinerario(string $presupuesto = '25.00'): array
    {
        $id = DB::table('itinerarios')->insertGetId([
            'turista_id' => 42, 'destino_id' => 7, 'nombre' => 'Plan', 'dias' => 2, 'presupuesto_total' => $presupuesto,
        ]);
        $dia = DB::table('itinerario_dias')->insertGetId(['itinerario_id' => $id, 'numero_dia' => 1, 'fecha' => '2026-11-16']);

        return [$id, $dia];
    }
}
