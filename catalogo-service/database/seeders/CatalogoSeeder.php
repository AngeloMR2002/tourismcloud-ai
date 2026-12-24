<?php

namespace Database\Seeders;

use App\Auth\EmpresaActual;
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

/**
 * Catálogo de Antonella Tours (Chimbote) según el levantamiento de información con la empresa.
 *
 * Datos confirmados: lugares, paquetes, duraciones, reseñas y coordenadas de los atractivos, del Hotel
 * Remanso y de la agencia. Precios y horarios: entrada de cada atractivo, precio por persona de cada
 * paquete, rango de precio de cada establecimiento y horario por día; el operador y el proveedor los
 * ajustan desde su panel. Datos supuestos a confirmar con la empresa: coordenadas de los destinos (centro
 * de cada ciudad) y orden de las paradas del City Tour. Datos pendientes: direcciones, y coordenadas del
 * Salón de la Causa y de los puntos de partida de los paquetes. Los destinos nacionales se registran
 * inactivos y sin operador hasta tener sus lugares.
 */
class CatalogoSeeder extends Seeder
{
    /** Organización «Agencia de prueba · Andes» de BackendSeeder (solo local). */
    private const int EMPRESA_PRUEBA_ANDES = 2;

    /**
     * Reseñas publicadas de la agencia; las cuentas 101–103 las crea EmpresaSeeder en backend.
     *
     * @var array<int, array{puntuacion: int, comentario: ?string}>
     */
    private const array RESENAS_AGENCIA = [
        101 => [
            'puntuacion' => 5,
            'comentario' => "Recomiendo la responsabilidad, el hacernos sentir en familia y el buen trato.\nYo personalmente muy agradecida a Antonella Tours por hacerme conocer muchos lugares de nuestro Perú y sentirme feliz de viajar con ellos y tambien fuera del Perú, se que seguire viajando con ellos Dios mediante.\nLO RECOMIENDO DE CORAZON",
        ],
        102 => ['puntuacion' => 5, 'comentario' => null],
        103 => [
            'puntuacion' => 5,
            'comentario' => 'ES MUY CONFIABLE SEGURO  Y  ECONÓMICO Y SIENTA CE PRIVILEGIADO POR SABER ELEGIR LA CALIDAD Y EXCELENCIA DE LA AGENCIA DE VIAJE ANTONELA TOURS  CON LA MEJOR GUÍA SELECCIONADA DE TURISMO PARA USTED Y PARA TODO EL MUNDO',
        ],
    ];

    /**
     * Destinos nacionales que ofrece la empresa; se activan cuando se registren sus lugares y precios.
     *
     * @var array<string, array{region: string, ciudad: string, latitud: float, longitud: float, descripcion: string}>
     */
    private const array DESTINOS_NACIONALES = [
        'Huaraz' => ['region' => 'Áncash', 'ciudad' => 'Huaraz', 'latitud' => -9.5278, 'longitud' => -77.5278, 'descripcion' => 'Paquetes a los Andes de Áncash.'],
        'Cajamarca' => ['region' => 'Cajamarca', 'ciudad' => 'Cajamarca', 'latitud' => -7.1638, 'longitud' => -78.5003, 'descripcion' => 'Salidas especiales por el carnaval de Cajamarca.'],
        'Tumbes' => ['region' => 'Tumbes', 'ciudad' => 'Tumbes', 'latitud' => -3.5669, 'longitud' => -80.4515, 'descripcion' => 'Ruta del norte; salida suspendida por la empresa.'],
        'Selva Central' => ['region' => 'Junín', 'ciudad' => 'La Merced', 'latitud' => -11.0547, 'longitud' => -75.3286, 'descripcion' => 'Circuito por la selva central de Junín y Pasco.'],
        'Tarapoto' => ['region' => 'San Martín', 'ciudad' => 'Tarapoto', 'latitud' => -6.4882, 'longitud' => -76.3600, 'descripcion' => 'Paquetes a la selva de San Martín.'],
        'Ayacucho' => ['region' => 'Ayacucho', 'ciudad' => 'Ayacucho', 'latitud' => -13.1588, 'longitud' => -74.2239, 'descripcion' => 'Salidas especiales por el carnaval ayacuchano.'],
        'Huancayo' => ['region' => 'Junín', 'ciudad' => 'Huancayo', 'latitud' => -12.0651, 'longitud' => -75.2049, 'descripcion' => 'Paquetes al valle del Mantaro.'],
        'Arequipa' => ['region' => 'Arequipa', 'ciudad' => 'Arequipa', 'latitud' => -16.4090, 'longitud' => -71.5375, 'descripcion' => 'Circuito Arequipa–Puno con visita al valle del Colca.'],
        'Puno' => ['region' => 'Puno', 'ciudad' => 'Puno', 'latitud' => -15.8402, 'longitud' => -70.0219, 'descripcion' => 'Circuito Arequipa–Puno y lago Titicaca.'],
    ];

    /**
     * Coordenadas tomadas por el equipo en Google Maps (latitud, longitud), redondeadas a 7 decimales.
     * Solo se aplican si el registro aún no tiene coordenadas, para no pisar correcciones hechas en el panel.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const array COORDENADAS = [
        'Cerro de la Juventud' => [-9.0634566, -78.6194423],
        'Caleta Colorada' => [-9.1995365, -78.5597805],
        'Plaza Mayor de Nuevo Chimbote' => [-9.1220905, -78.5311522],
        'Catedral de Nuevo Chimbote' => [-9.1212550, -78.5316863],
        'Plaza Grau' => [-9.0784001, -78.5900304],
        'Malecón de Chimbote' => [-9.0787408, -78.5906943],
        'Hotel Remanso' => [-9.1282180, -78.5245005],
        'Antonella Tours' => [-9.0791948, -78.5824397],
    ];

    /**
     * Horario que cargaban las primeras versiones del seeder (el mismo los 7 días). Un registro que aún lo
     * conserva recibe el horario actual; uno que el operador ya cambió desde el panel no se toca.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const array HORARIO_INICIAL = [
        'Cerro de la Juventud' => ['07:00', '20:00'],
        'Plaza Mayor de Nuevo Chimbote' => ['07:00', '20:00'],
        'Plaza Grau' => ['07:00', '20:00'],
        'Malecón de Chimbote' => ['07:00', '20:00'],
        'Catedral de Nuevo Chimbote' => ['07:00', '19:00'],
        'Plaza de Armas de Caraz' => ['07:00', '17:00'],
        'Salón de la Causa' => ['10:00', '17:00'],
        'Antonella Tours' => ['09:00', '19:00'],
        'Tour Isla Blanca' => ['07:00', '15:00'],
        'Cerro de la Juventud y experiencia gastronómica' => ['09:00', '15:00'],
        'Caleta Colorada diferenciado' => ['06:00', '11:00'],
        'City Tour Chimbote y Nuevo Chimbote' => ['08:00', '18:00'],
    ];

    private const array FIN_DE_SEMANA = ['sabado', 'domingo'];

    public function run(HorariosActividad $horariosActividad): void
    {
        $operador = $this->identificador('operador_id', 1);
        $proveedor = $this->identificador('proveedor_id', 2);

        // El catálogo inicial pertenece a la empresa oficial (Antonella Tours).
        $empresa = (string) config('app.empresa_organizacion_id');

        app(EmpresaActual::class)->dentroDe($empresa, fn () => DB::transaction(function () use ($horariosActividad, $operador, $proveedor): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::class]);

            $naturaleza = CategoriaInteres::firstOrCreate(['nombre' => 'Naturaleza']);
            $playas = CategoriaInteres::firstOrCreate(['nombre' => 'Playas']);
            $cultura = CategoriaInteres::firstOrCreate(['nombre' => 'Cultura e historia']);
            $gastronomia = CategoriaInteres::firstOrCreate(['nombre' => 'Gastronomía']);
            $aventura = CategoriaInteres::firstOrCreate(['nombre' => 'Aventura y caminatas']);
            CategoriaInteres::firstOrCreate(['nombre' => 'Festividades']);

            $chimbote = Destino::firstOrCreate(['nombre' => 'Chimbote'], [
                'pais' => 'Perú', 'region' => 'Áncash', 'ciudad' => 'Chimbote',
                'descripcion' => 'Chimbote y Nuevo Chimbote, con salidas a la bahía, Coishco y las caletas del litoral de Áncash.',
                'latitud' => -9.0745, 'longitud' => -78.5936, 'operador_id' => $operador, 'estado' => 'activo',
            ]);
            foreach (self::DESTINOS_NACIONALES as $nombre => $datos) {
                Destino::firstOrCreate(['nombre' => $nombre], [...$datos, 'pais' => 'Perú', 'estado' => 'inactivo']);
            }

            $espacioPublico = $this->semana('06:00', '22:00');
            $cerro = $this->atractivo($chimbote, [$naturaleza, $aventura], 'Cerro de la Juventud', 90, '0.00', $this->semana('07:00', '18:00'),
                'Mirador natural sobre la bahía de Chimbote, punto de partida de caminatas cortas.');
            $caleta = $this->atractivo($chimbote, [$playas, $naturaleza], 'Caleta Colorada', 180, '0.00', $this->semana('06:00', '18:00'),
                'Caleta del litoral de Áncash a la que se puede llegar caminando; espacio tranquilo para yoga y meditación.');
            $plazaMayor = $this->atractivo($chimbote, [$cultura], 'Plaza Mayor de Nuevo Chimbote', 30, '0.00', $espacioPublico,
                'Plaza principal de Nuevo Chimbote.');
            $catedral = $this->atractivo($chimbote, [$cultura], 'Catedral de Nuevo Chimbote', 30, '0.00',
                ['domingo' => ['abre' => '07:00', 'cierra' => '13:00']] + $this->semana('07:00', '19:00'),
                'Catedral de la diócesis de Chimbote, frente a la Plaza Mayor de Nuevo Chimbote.');
            $plazaGrau = $this->atractivo($chimbote, [$cultura], 'Plaza Grau', 30, '0.00', $espacioPublico,
                'Plaza del centro de Chimbote dedicada al almirante Miguel Grau.');
            $malecon = $this->atractivo($chimbote, [$cultura, $playas], 'Malecón de Chimbote', 45, '0.00', $espacioPublico,
                'Paseo frente a la bahía, con vista al puerto y a la historia pesquera y siderúrgica de la ciudad.');

            // Precio por persona en soles. Las salidas grupales (Isla Blanca y Caleta) solo salen el fin de semana.
            $actividades = [
                ['Tour Isla Blanca', 300, '80.00', [$naturaleza, $playas, $aventura], $this->semana('07:00', '12:00', self::FIN_DE_SEMANA),
                    'Travesía en embarcación certificada con capitán, dos asistentes y guía; incluye caminata por la isla y tiempo de playa.'],
                ['Cerro de la Juventud y experiencia gastronómica', 240, '60.00', [$aventura, $gastronomia], $this->semana('09:00', '13:00'),
                    'Caminata al Cerro de la Juventud y almuerzo de causa en el Salón de la Causa de Coishco o ceviche preparado en vivo.'],
                ['Caleta Colorada diferenciado', 300, '50.00', [$playas, $naturaleza], $this->semana('06:00', '11:00', self::FIN_DE_SEMANA),
                    'Salida temprana a Caleta Colorada con ingreso caminando y espacio para yoga o meditación.'],
                ['City Tour Chimbote y Nuevo Chimbote', 240, '35.00', [$cultura], $this->semana('09:00', '13:00'),
                    'Medio día flexible por la Plaza Mayor, la Catedral, la Plaza Grau y el Malecón, con la historia de la ciudad y la siderúrgica.'],
            ];
            foreach ($actividades as [$nombre, $duracion, $costo, $categorias, $horas, $descripcion]) {
                $actividad = Actividad::withTrashed()->firstOrCreate(['destino_id' => $chimbote->id, 'nombre' => $nombre], [
                    'descripcion' => $descripcion, 'costo' => $costo, 'duracion_estimada_min' => $duracion, 'estado' => 'activo',
                ]);
                if ($actividad->wasRecentlyCreated) {
                    $actividad->categorias()->attach(array_map(fn (CategoriaInteres $categoria): int => $categoria->id, $categorias));
                    $horariosActividad->guardar($actividad, $horas);

                    continue;
                }
                if ((float) $actividad->costo === 0.0) {
                    $actividad->forceFill(['costo' => $costo])->save();
                }
                if ($this->conservaHorarioInicial('actividad_id', $actividad->id, $nombre)) {
                    $horariosActividad->guardar($actividad, $horas);
                }
            }

            $this->establecimiento($chimbote, $proveedor, [$gastronomia], 'Salón de la Causa', 'restaurante', 'Bajo', 'Coishco',
                'Restaurante de Coishco donde se sirve la causa de la experiencia gastronómica.',
                $this->semana('10:00', '17:00', ['martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo']));
            $this->establecimiento($chimbote, $proveedor, [], 'Hotel Remanso', 'hotel', 'Medio', 'Chimbote',
                'Hotel aliado de Antonella Tours para el alojamiento de sus pasajeros.', $this->semana('00:00', '23:59'));
            $agencia = $this->establecimiento($chimbote, null, [], 'Antonella Tours', 'agencia', 'Medio', 'Chimbote · Nuevo Chimbote',
                'Agencia de viajes y turismo de Chimbote desde 2002: tours locales, paquetes nacionales y viajes de promoción. Atención por WhatsApp.',
                ['sabado' => ['abre' => '09:00', 'cierra' => '13:00']]
                    + $this->semana('09:00', '19:00', ['lunes', 'martes', 'miercoles', 'jueves', 'viernes']));

            $ruta = Ruta::firstOrCreate(['destino_id' => $chimbote->id, 'nombre' => 'City Tour Chimbote y Nuevo Chimbote'], [
                'descripcion' => 'Recorrido urbano por Nuevo Chimbote y el centro de Chimbote.',
                'duracion_estimada_min' => 240, 'estado' => 'activo',
            ]);
            if ($ruta->wasRecentlyCreated) {
                $ruta->paradas()->createMany([
                    ['atractivo_id' => $plazaMayor->id, 'orden' => 1],
                    ['atractivo_id' => $catedral->id, 'orden' => 2],
                    ['atractivo_id' => $plazaGrau->id, 'orden' => 3],
                    ['atractivo_id' => $malecon->id, 'orden' => 4],
                ]);
            }

            foreach (self::RESENAS_AGENCIA as $usuario => $resena) {
                Valoracion::firstOrCreate(
                    ['usuario_id' => $usuario, 'valorable_type' => 'establecimiento', 'valorable_id' => $agencia->id],
                    [...$resena, 'visita_verificada' => false],
                );
            }
        }));

        if (app()->environment(['local', 'testing']) || config('app.datos_demo')) {
            $this->catalogoAgenciaAndes();
        }
    }

    /**
     * Catálogo mínimo de una segunda empresa, solo en local, para comprobar a mano
     * que cada empresa ve únicamente sus datos (operador demo: carlos.guia).
     */
    private function catalogoAgenciaAndes(): void
    {
        $operador = $this->identificador('operador_andes_id', 7);

        app(EmpresaActual::class)->dentroDe((string) self::EMPRESA_PRUEBA_ANDES, fn () => DB::transaction(function () use ($operador): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [self::class.'::andes']);

            $naturaleza = CategoriaInteres::firstOrCreate(['nombre' => 'Naturaleza']);
            $aventura = CategoriaInteres::firstOrCreate(['nombre' => 'Aventura y caminatas']);
            $cultura = CategoriaInteres::firstOrCreate(['nombre' => 'Cultura e historia']);

            $caraz = Destino::firstOrCreate(['nombre' => 'Caraz'], [
                'pais' => 'Perú', 'region' => 'Áncash', 'ciudad' => 'Caraz',
                'descripcion' => 'Destino de prueba de la Agencia de prueba · Andes, puerta de entrada a la Cordillera Blanca.',
                'operador_id' => $operador, 'estado' => 'activo',
            ]);
            // Laguna Parón: boleto de un día del Parque Nacional Huascarán.
            $laguna = $this->atractivo($caraz, [$naturaleza, $aventura], 'Laguna Parón', 240, '30.00', $this->semana('07:00', '17:00'),
                'Laguna glaciar de la Cordillera Blanca, rodeada de nevados.');
            $plaza = $this->atractivo($caraz, [$cultura], 'Plaza de Armas de Caraz', 30, '0.00', $this->semana('06:00', '22:00'),
                'Plaza principal de Caraz, punto de encuentro de las salidas.');

            $ruta = Ruta::firstOrCreate(['destino_id' => $caraz->id, 'nombre' => 'Caraz y Laguna Parón'], [
                'descripcion' => 'Salida desde la Plaza de Armas de Caraz hacia la Laguna Parón.',
                'duracion_estimada_min' => 360, 'estado' => 'activo',
            ]);
            if ($ruta->wasRecentlyCreated) {
                $ruta->paradas()->createMany([
                    ['atractivo_id' => $plaza->id, 'orden' => 1],
                    ['atractivo_id' => $laguna->id, 'orden' => 2],
                ]);
            }
        }));
    }

    /**
     * Precio y horario de un registro que ya existía: se actualizan solo si conservan el valor de la carga
     * inicial (entrada 0, rango «Medio», horario de HORARIO_INICIAL), para no pisar cambios hechos en el panel.
     *
     * @param  list<CategoriaInteres>  $categorias
     * @param  array<string, array{abre: string, cierra: string}>  $horas  por día; un día ausente está cerrado
     */
    private function atractivo(Destino $destino, array $categorias, string $nombre, int $duracion, string $costo, array $horas, string $descripcion): Atractivo
    {
        $atractivo = Atractivo::withTrashed()->firstOrCreate(
            ['destino_id' => $destino->id, 'nombre' => $nombre],
            ['descripcion' => $descripcion, 'costo_entrada' => $costo, 'duracion_estimada_min' => $duracion, 'estado' => 'activo'],
        );
        if ($atractivo->wasRecentlyCreated) {
            $atractivo->categorias()->attach(array_map(fn (CategoriaInteres $categoria): int => $categoria->id, $categorias));
            $this->horario('atractivo_id', $atractivo->id, $horas);
        } else {
            if ((float) $atractivo->costo_entrada === 0.0 && (float) $costo !== 0.0) {
                $atractivo->forceFill(['costo_entrada' => $costo])->save();
            }
            if ($this->conservaHorarioInicial('atractivo_id', $atractivo->id, $nombre)) {
                $this->horario('atractivo_id', $atractivo->id, $horas);
            }
        }
        $this->ubicar($atractivo, $nombre);

        return $atractivo;
    }

    /**
     * @param  list<CategoriaInteres>  $categorias
     * @param  array<string, array{abre: string, cierra: string}>  $horas  por día; un día ausente está cerrado
     */
    private function establecimiento(Destino $destino, ?int $proveedor, array $categorias, string $nombre, string $tipo, string $rangoPrecio, string $direccion, string $descripcion, array $horas): Establecimiento
    {
        $establecimiento = Establecimiento::withTrashed()->firstOrCreate(['destino_id' => $destino->id, 'nombre' => $nombre], [
            'proveedor_id' => $proveedor, 'tipo' => $tipo, 'rango_precio' => $rangoPrecio, 'descripcion' => $descripcion,
            'direccion' => $direccion, 'estado' => 'activo',
        ]);
        if ($establecimiento->wasRecentlyCreated) {
            $establecimiento->categorias()->attach(array_map(fn (CategoriaInteres $categoria): int => $categoria->id, $categorias));
            $this->horario('establecimiento_id', $establecimiento->id, $horas);
        } else {
            if ($establecimiento->rango_precio === 'Medio' && $rangoPrecio !== 'Medio') {
                $establecimiento->forceFill(['rango_precio' => $rangoPrecio])->save();
            }
            if ($this->conservaHorarioInicial('establecimiento_id', $establecimiento->id, $nombre)) {
                $this->horario('establecimiento_id', $establecimiento->id, $horas);
            }
        }
        $this->ubicar($establecimiento, $nombre);

        return $establecimiento;
    }

    /**
     * Mismo horario en los días indicados (por defecto, toda la semana).
     *
     * @param  list<string>  $dias
     * @return array<string, array{abre: string, cierra: string}>
     */
    private function semana(string $abre, string $cierra, array $dias = HorariosActividad::DIAS): array
    {
        return array_fill_keys($dias, ['abre' => $abre, 'cierra' => $cierra]);
    }

    private function conservaHorarioInicial(string $columna, int $id, string $nombre): bool
    {
        $inicial = self::HORARIO_INICIAL[$nombre] ?? null;
        if ($inicial === null) {
            return false;
        }

        $actual = DB::table('horarios')->where($columna, $id)->get()
            ->mapWithKeys(fn (object $fila): array => [$fila->dia => [substr($fila->hora_inicio, 0, 5), substr($fila->hora_fin, 0, 5)]])
            ->sortKeys()->all();
        $esperado = array_fill_keys(HorariosActividad::DIAS, $inicial);
        ksort($esperado);

        return $actual === $esperado;
    }

    private function ubicar(Atractivo|Establecimiento $recurso, string $nombre): void
    {
        $coordenadas = self::COORDENADAS[$nombre] ?? null;
        if ($coordenadas !== null && $recurso->latitud === null && $recurso->longitud === null) {
            $recurso->forceFill(['latitud' => $coordenadas[0], 'longitud' => $coordenadas[1]])->save();
        }
    }

    /** @param  array<string, array{abre: string, cierra: string}>  $horas */
    private function horario(string $columna, int $id, array $horas): void
    {
        $filas = [];
        foreach (HorariosActividad::DIAS as $dia) {
            if (isset($horas[$dia])) {
                $filas[] = [$columna => $id, 'dia' => $dia, 'hora_inicio' => $horas[$dia]['abre'], 'hora_fin' => $horas[$dia]['cierra']];
            }
        }

        DB::table('horarios')->where($columna, $id)->delete();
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
