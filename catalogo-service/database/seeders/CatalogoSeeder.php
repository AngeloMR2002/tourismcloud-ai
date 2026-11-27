<?php

namespace Database\Seeders;

use App\Modules\Actividades\Models\Actividad;
use App\Modules\Actividades\Services\HorariosActividad;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Establecimientos\Models\Establecimiento;
use App\Modules\Rutas\Models\Ruta;
use App\Modules\Valoraciones\Models\Valoracion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CatalogoSeeder extends Seeder
{
    public function run(HorariosActividad $horariosActividad): void
    {
        $operador = $this->identificador('operador_id', 1);
        $proveedor = $this->identificador('proveedor_id', 2);
        $turista = $this->identificador('turista_id', 4);

        DB::transaction(function () use ($horariosActividad, $operador, $proveedor, $turista): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::class]);

            $cultura = CategoriaInteres::firstOrCreate(['nombre' => 'Demo · Cultura']);
            $naturaleza = CategoriaInteres::firstOrCreate(['nombre' => 'Demo · Naturaleza']);
            $gastronomia = CategoriaInteres::firstOrCreate(['nombre' => 'Demo · Gastronomía']);

            $cusco = Destino::firstOrCreate(['nombre' => 'Demo · Cusco'], [
                'pais' => 'Perú', 'region' => 'Cusco', 'ciudad' => 'Cusco',
                'descripcion' => 'Destino de prueba para recorrer el catálogo y planificar un itinerario.',
                'latitud' => -13.5320, 'longitud' => -71.9675, 'operador_id' => $operador, 'estado' => 'activo',
            ]);
            $arequipa = Destino::firstOrCreate(['nombre' => 'Demo · Arequipa'], [
                'pais' => 'Perú', 'region' => 'Arequipa', 'ciudad' => 'Arequipa',
                'latitud' => -16.4090, 'longitud' => -71.5375, 'operador_id' => $operador, 'estado' => 'activo',
            ]);

            $museo = $this->atractivo($cusco, $cultura, 'Demo · Museo del valle', '25.00', 60);
            $mirador = $this->atractivo($cusco, $naturaleza, 'Demo · Mirador andino', '0.00', 45);
            $this->atractivo($arequipa, $cultura, 'Demo · Patio de sillar', '15.00', 45);

            $caminata = Actividad::withTrashed()->firstOrCreate([
                'destino_id' => $cusco->id, 'nombre' => 'Demo · Caminata del valle',
            ], ['costo' => '45.00', 'duracion_estimada_min' => 120, 'estado' => 'activo']);
            if ($caminata->wasRecentlyCreated) {
                $caminata->categorias()->attach($naturaleza->id);
                $horariosActividad->guardar($caminata, array_fill_keys(
                    ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'],
                    ['abre' => '08:00', 'cierra' => '13:00'],
                ));
            }

            Actividad::withTrashed()->firstOrCreate([
                'destino_id' => $cusco->id, 'nombre' => 'Demo · Taller fuera de temporada',
            ], ['costo' => '30.00', 'duracion_estimada_min' => 60, 'estado' => 'inactivo']);

            $restaurante = Establecimiento::withTrashed()->firstOrCreate([
                'destino_id' => $cusco->id, 'nombre' => 'Demo · Cocina del valle',
            ], [
                'proveedor_id' => $proveedor, 'tipo' => 'restaurante', 'rango_precio' => 'Medio',
                'direccion' => 'Centro de Cusco · dirección de demostración', 'estado' => 'activo',
            ]);
            if ($restaurante->wasRecentlyCreated) {
                $restaurante->categorias()->attach($gastronomia->id);
                $this->horario('establecimiento_id', $restaurante->id, '12:00', '20:00');
            }

            $ruta = Ruta::firstOrCreate(['destino_id' => $cusco->id, 'nombre' => 'Demo · Museo y mirador'], [
                'descripcion' => 'Recorrido de prueba con dos paradas y un costo referencial de S/ 25.',
                'distancia_km' => '3.50', 'duracion_estimada_min' => 150, 'estado' => 'activo',
            ]);
            if ($ruta->wasRecentlyCreated) {
                $ruta->paradas()->createMany([
                    ['atractivo_id' => $museo->id, 'orden' => 1],
                    ['atractivo_id' => $mirador->id, 'orden' => 2],
                ]);
            }

            foreach (['atractivo' => $museo, 'establecimiento' => $restaurante] as $tipo => $recurso) {
                if ($recurso->wasRecentlyCreated) {
                    Valoracion::firstOrCreate(
                        ['usuario_id' => $turista, 'valorable_type' => $tipo, 'valorable_id' => $recurso->id],
                        ['puntuacion' => 5, 'comentario' => 'Valoración de demostración.', 'visita_verificada' => false],
                    );
                }
            }
        });
    }

    private function atractivo(Destino $destino, CategoriaInteres $categoria, string $nombre, string $costo, int $duracion): Atractivo
    {
        $atractivo = Atractivo::withTrashed()->firstOrCreate(
            ['destino_id' => $destino->id, 'nombre' => $nombre],
            ['costo_entrada' => $costo, 'duracion_estimada_min' => $duracion, 'estado' => 'activo'],
        );
        if ($atractivo->wasRecentlyCreated) {
            $atractivo->categorias()->attach($categoria->id);
            $this->horario('atractivo_id', $atractivo->id, '09:00', '18:00');
        }

        return $atractivo;
    }

    private function horario(string $columna, int $id, string $abre, string $cierra): void
    {
        $filas = [];
        foreach (HorariosActividad::DIAS as $dia) {
            $filas[] = [$columna => $id, 'dia' => $dia, 'hora_inicio' => $abre, 'hora_fin' => $cierra];
        }

        DB::table('horarios')->insert($filas);
    }

    private function identificador(string $campo, int $demoLocal): int
    {
        $valor = config('catalogo_demo.'.$campo);
        // Una variable vacía (CATALOGO_DEMO_*_ID=) se trata como no configurada.
        if (($valor === null || $valor === '') && app()->environment(['local', 'testing'])) {
            return $demoLocal;
        }

        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new RuntimeException('Configura CATALOGO_DEMO_'.strtoupper($campo).' con un ID de prueba de backend.');
        }

        return $id;
    }
}
