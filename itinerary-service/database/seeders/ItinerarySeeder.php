<?php

namespace Database\Seeders;

use App\Auth\IdentidadVerificada;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Preferencias\Models\PreferenciaTurista;
use App\Services\ConsultaCatalogo;
use Illuminate\Database\Seeder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ItinerarySeeder extends Seeder
{
    public function run(ConsultaCatalogo $catalogo): void
    {
        $turista = $this->turista();
        $identidad = new IdentidadVerificada($turista, 'turista', 'activo');

        try {
            $destino = $this->recurso($catalogo, $identidad, 'destino', 'Chimbote', [
                'activos' => 1, 'organizacion_id' => config('app.empresa_organizacion_id'),
            ]);
            $filtros = ['activos' => 1, 'destino_id' => $destino['id']];
            $malecon = $this->recurso($catalogo, $identidad, 'atractivo', 'Malecón de Chimbote', $filtros);
            $cerro = $this->recurso($catalogo, $identidad, 'atractivo', 'Cerro de la Juventud', $filtros);
            $cityTour = $this->recurso($catalogo, $identidad, 'actividad', 'City Tour Chimbote y Nuevo Chimbote', $filtros);
            $restaurante = $this->recurso($catalogo, $identidad, 'establecimiento', 'Salón de la Causa', $filtros);
            $categorias = $catalogo->buscar('categoria', [], $identidad)->whereIn('nombre', ['Cultura e historia', 'Playas']);
        } catch (HttpResponseException $error) {
            throw new RuntimeException('No se pudo consultar Catálogo. Revisa CATALOGO_URL y la firma de servicio.', previous: $error);
        }

        if ($categorias->count() !== 2 || $categorias->pluck('nombre')->unique()->count() !== 2) {
            throw new RuntimeException('Carga primero las categorías de CatalogoSeeder en Catálogo.');
        }

        DB::transaction(function () use ($turista, $destino, $categorias, $malecon, $cerro, $cityTour, $restaurante): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::class]);

            $preferencia = PreferenciaTurista::firstOrCreate(['turista_id' => $turista], [
                'presupuesto_max' => '120.00',
                'dias_disponibles' => 2,
                'hora_inicio_preferida' => '08:00',
                'hora_fin_preferida' => '18:00',
            ]);
            if ($preferencia->wasRecentlyCreated) {
                DB::table('preferencia_categoria')->insert($categorias->map(fn (array $categoria): array => [
                    'preferencia_id' => $preferencia->id,
                    'categoria_id' => $categoria['id'],
                ])->values()->all());
            }

            $itinerario = Itinerario::firstOrCreate(['turista_id' => $turista, 'nombre' => 'Demo · Dos días en Chimbote'], [
                'organizacion_id' => $destino['organizacion_id'],
                'destino_id' => $destino['id'],
                'preferencia_id' => $preferencia->id,
                'descripcion' => 'Plan de demostración con el City Tour, almuerzo en Coishco y el Malecón; el segundo día, el Cerro de la Juventud.',
                'presupuesto_total' => '120.00',
                'dias' => 2,
                'estado' => 'guardado',
            ]);
            if (! $itinerario->wasRecentlyCreated) {
                return;
            }

            // Martes: el Salón de la Causa cierra los lunes y el City Tour sale a las 09:00.
            $martes = Carbon::today()->next(Carbon::TUESDAY);
            $diaUno = $itinerario->diasItinerario()->create(['numero_dia' => 1, 'fecha' => $martes->toDateString()]);
            $diaUno->items()->createMany([
                ['entidad_tipo' => 'actividad', 'entidad_id' => $cityTour['id'], 'hora_inicio' => '09:00', 'hora_fin' => '13:00', 'orden' => 1, 'costo_estimado' => $cityTour['costo']],
                ['entidad_tipo' => 'establecimiento', 'entidad_id' => $restaurante['id'], 'hora_inicio' => '13:30', 'hora_fin' => '14:30', 'orden' => 2, 'costo_estimado' => '35.00'],
                ['entidad_tipo' => 'atractivo', 'entidad_id' => $malecon['id'], 'hora_inicio' => '16:00', 'hora_fin' => '16:45', 'orden' => 3, 'costo_estimado' => $malecon['costo_entrada']],
            ]);
            $diaDos = $itinerario->diasItinerario()->create(['numero_dia' => 2, 'fecha' => $martes->copy()->addDay()->toDateString()]);
            $diaDos->items()->create([
                'entidad_tipo' => 'atractivo', 'entidad_id' => $cerro['id'], 'hora_inicio' => '09:00', 'hora_fin' => '10:30', 'orden' => 1, 'costo_estimado' => $cerro['costo_entrada'],
            ]);
        });
    }

    private function recurso(ConsultaCatalogo $catalogo, IdentidadVerificada $identidad, string $tipo, string $nombre, array $filtros): array
    {
        $recursos = $catalogo->buscar($tipo, $filtros, $identidad)->whereStrict('nombre', $nombre);
        if ($recursos->count() !== 1) {
            throw new RuntimeException("Se esperaba un único recurso activo «{$nombre}» en Catálogo. Revisa CatalogoSeeder.");
        }

        return $recursos->first();
    }

    private function turista(): string
    {
        $valor = config('itinerary_demo.turista_id');
        // Una variable vacía (ITINERARY_DEMO_TURISTA_ID=) se trata como no configurada.
        if (($valor === null || $valor === '') && app()->environment(['local', 'testing'])) {
            return '4';
        }

        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new RuntimeException('Configura ITINERARY_DEMO_TURISTA_ID con el ID de un turista de prueba de backend.');
        }

        return (string) $id;
    }
}
