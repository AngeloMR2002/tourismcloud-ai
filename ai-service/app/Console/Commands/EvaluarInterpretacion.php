<?php

namespace App\Console\Commands;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use App\Modules\GeneracionItinerarios\Providers\GeminiProvider;
use App\Modules\GeneracionItinerarios\Services\ContextoLLM;
use App\Modules\GeneracionItinerarios\Services\InterpretadorIndicaciones;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use JsonException;

/**
 * Evalúa la etapa de interpretación (E2 del protocolo de evaluación de la IA) con casos de respuesta conocida.
 *
 * Llama directamente a Gemini con las mismas instrucciones y el mismo contexto que la generación real, sin pasar
 * por el selector (que lee la configuración de Firestore) ni por el catálogo (las opciones vienen del archivo).
 * Para no saturar la cuota del modelo hace una llamada a la vez, espera entre llamadas y se detiene ante el primer
 * error de límite o de servicio. Al reanudar con el mismo --salida se omiten las ejecuciones ya completadas.
 */
final class EvaluarInterpretacion extends Command
{
    protected $signature = 'itinerarios:evaluar-interpretacion
        {--archivo= : JSON con el catálogo y los casos (por defecto, database/evaluacion/casos-interpretacion.json)}
        {--salida= : CSV de resultados; si ya existe, se reanuda omitiendo las ejecuciones completadas}
        {--todos : Incluye los casos que no son del núcleo}
        {--pausa=20 : Segundos de espera entre llamadas al modelo (0 a 600)}';

    protected $description = 'Evalúa con Gemini la interpretación de indicaciones con casos de respuesta conocida';

    /** Errores que indican saturación o un problema de configuración: seguir solo empeoraría el bloqueo. */
    private const DETENER = ['limite', 'servicio_no_disponible', 'autenticacion', 'sin_configuracion', 'conexion'];

    private const CAMPOS = ['destino', 'fecha_inicio', 'fecha_fin', 'dias', 'presupuesto_maximo', 'jornada_preferida'];

    private const COLUMNAS = [
        'caso', 'repeticion', 'grupo', 'estado', 'error', 'duracion_ms',
        ...self::CAMPOS, 'intereses', 'destino_texto', 'preferencias',
    ];

    public function handle(ContextoLLM $contexto): int
    {
        $pausa = filter_var($this->option('pausa'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 600]]);
        if ($pausa === false) {
            $this->error('Indica una pausa de 0 a 600 segundos.');

            return self::INVALID;
        }

        $archivo = $this->option('archivo') ?: database_path('evaluacion/casos-interpretacion.json');
        $definicion = $this->leerDefinicion($archivo);
        if ($definicion === null) {
            return self::INVALID;
        }
        ['catalogo' => $catalogo, 'casos' => $casos] = $definicion;

        $salida = $this->option('salida') ?: storage_path('app/evaluacion/interpretacion-'.date('Ymd-His').'.csv');
        $completadas = $this->ejecucionesCompletadas($salida);
        $pendientes = [];
        foreach ($casos as $caso) {
            if (! $caso['nucleo'] && ! $this->option('todos')) {
                continue;
            }
            for ($repeticion = 1; $repeticion <= $caso['repeticiones']; $repeticion++) {
                if (! isset($completadas[$caso['id'].'-'.$repeticion])) {
                    $pendientes[] = [$caso, $repeticion];
                }
            }
        }

        $modelo = config('ia.gemini.modelo');
        $this->info(sprintf('Modelo: %s · llamadas pendientes: %d · pausa: %d s', $modelo ?: '(sin configurar)', count($pendientes), $pausa));
        $this->line('Resultados: '.$salida);

        $directorio = dirname($salida);
        if (! is_dir($directorio) && ! mkdir($directorio, 0775, true) && ! is_dir($directorio)) {
            $this->error('No se pudo crear la carpeta de resultados.');

            return self::FAILURE;
        }
        $nuevo = ! is_file($salida) || filesize($salida) === 0;
        $csv = fopen($salida, 'ab');
        if ($csv === false) {
            $this->error('No se pudo abrir el archivo de resultados.');

            return self::FAILURE;
        }
        if ($nuevo) {
            fputcsv($csv, self::COLUMNAS, escape: '');
        }

        $proveedor = new GeminiProvider(is_string($modelo) ? $modelo : null);
        $detenido = false;
        foreach ($pendientes as $indice => [$caso, $repeticion]) {
            if ($indice > 0 && $pausa > 0) {
                Sleep::for($pausa)->seconds();
            }

            $inicio = hrtime(true);
            try {
                $respuesta = $proveedor->generar(
                    InterpretadorIndicaciones::INSTRUCCIONES,
                    $contexto->interpretar(['indicaciones' => $caso['indicaciones']], null, $catalogo),
                );
                $fila = $this->aplicados($respuesta, $catalogo) + ['estado' => 'ok', 'error' => ''];
            } catch (LLMException $error) {
                $fila = ['estado' => 'error', 'error' => $error->motivo];
                $detenido = in_array($error->motivo, self::DETENER, true);
            }

            $fila += [
                'caso' => $caso['id'], 'repeticion' => $repeticion, 'grupo' => $caso['grupo'],
                'duracion_ms' => intdiv(hrtime(true) - $inicio, 1_000_000),
            ];
            fputcsv($csv, array_map(fn (string $columna): string => $this->celda($fila[$columna] ?? null), self::COLUMNAS), escape: '');
            $this->line(sprintf('Caso %d (%d/%d): %s', $caso['id'], $repeticion, $caso['repeticiones'], $fila['estado'] === 'ok' ? 'ok' : 'error '.$fila['error']));

            if ($detenido) {
                break;
            }
        }
        fclose($csv);

        if ($detenido) {
            $this->error('Se detuvo la evaluación para no saturar la cuota del modelo.');
            $this->line('Reanuda más tarde con: php artisan itinerarios:evaluar-interpretacion --salida="'.$salida.'"'.($this->option('todos') ? ' --todos' : ''));

            return self::FAILURE;
        }

        $this->resumen($salida, $casos);

        return self::SUCCESS;
    }

    /** @return array{catalogo: array, casos: list<array>}|null */
    private function leerDefinicion(string $archivo): ?array
    {
        try {
            $datos = json_decode((string) @file_get_contents($archivo), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->error('No se pudo leer el archivo de casos: '.$archivo);

            return null;
        }

        $valido = is_array($datos['catalogo']['destinos'] ?? null) && is_array($datos['catalogo']['categorias'] ?? null)
            && is_array($datos['casos'] ?? null) && array_is_list($datos['casos']);
        $ids = [];
        foreach ($valido ? $datos['casos'] : [] as $caso) {
            $valido = $valido && is_int($caso['id'] ?? null) && ! isset($ids[$caso['id']])
                && is_string($caso['grupo'] ?? null) && is_bool($caso['nucleo'] ?? null)
                && is_int($caso['repeticiones'] ?? null) && $caso['repeticiones'] >= 1 && $caso['repeticiones'] <= 5
                && is_string($caso['indicaciones'] ?? null) && trim($caso['indicaciones']) !== ''
                && is_array($caso['esperado'] ?? null);
            $ids[$caso['id'] ?? ''] = true;
        }
        if (! $valido) {
            $this->error('El archivo de casos no tiene la estructura esperada.');

            return null;
        }

        return ['catalogo' => $datos['catalogo'], 'casos' => $datos['casos']];
    }

    /** @return array<string, true> Ejecuciones «caso-repetición» ya completadas en el archivo de resultados. */
    private function ejecucionesCompletadas(string $salida): array
    {
        $completadas = [];
        foreach ($this->filas($salida) as $fila) {
            if ($fila['estado'] === 'ok') {
                $completadas[$fila['caso'].'-'.$fila['repeticion']] = true;
            }
        }

        return $completadas;
    }

    /** Los valores que la aplicación aplicaría al motor, calculados con las mismas reglas que InterpretadorIndicaciones. */
    private function aplicados(array $respuesta, array $catalogo): array
    {
        $destino = null;
        if (is_string($respuesta['destino'])) {
            $ids = InterpretadorIndicaciones::idsPorNombre([$respuesta['destino']], $catalogo['destinos'], soloActivos: true);
            $destino = $ids === [] ? null : $this->nombre($catalogo['destinos'], $ids[0]);
        }

        $intereses = array_map(
            fn (int $id): ?string => $this->nombre($catalogo['categorias'], $id),
            InterpretadorIndicaciones::idsPorNombre($respuesta['intereses'], $catalogo['categorias']),
        );
        sort($intereses);

        $presupuesto = $respuesta['presupuesto_maximo'];
        if (is_string($presupuesto) && is_numeric($presupuesto)) {
            $presupuesto = number_format((float) $presupuesto, 2, '.', '');
        }

        return [
            'destino' => $destino,
            'fecha_inicio' => $respuesta['fecha_inicio'],
            'fecha_fin' => $respuesta['fecha_fin'] ?? $this->fechaFin($respuesta['fecha_inicio'], $respuesta['dias']),
            'dias' => $respuesta['dias'],
            'presupuesto_maximo' => $presupuesto,
            'jornada_preferida' => $respuesta['jornada_preferida'],
            'intereses' => implode(' | ', $intereses),
            'destino_texto' => $respuesta['destino'],
            'preferencias' => implode(' | ', $respuesta['preferencias']),
        ];
    }

    /** Igual que la aplicación: sin fecha de fin explícita, se calcula con la fecha de inicio y los días. */
    private function fechaFin(?string $inicio, ?int $dias): ?string
    {
        $fecha = is_string($inicio) ? DateTimeImmutable::createFromFormat('!Y-m-d', $inicio) : false;
        if ($fecha === false || $fecha->format('Y-m-d') !== $inicio || $dias === null || $dias < 1 || $dias > 60) {
            return null;
        }

        return $fecha->modify('+'.($dias - 1).' days')->format('Y-m-d');
    }

    private function nombre(array $registros, int $id): ?string
    {
        foreach ($registros as $registro) {
            if ((int) $registro['id'] === $id) {
                return $registro['nombre'];
            }
        }

        return null;
    }

    /** Texto de una celda; neutraliza fórmulas para que una respuesta del modelo no se ejecute al abrir el CSV. */
    private function celda(mixed $valor): string
    {
        $texto = $valor === null ? '' : (string) $valor;

        return preg_match('/\A[=+\-@\t\r]/', $texto) === 1 ? "'".$texto : $texto;
    }

    /** @return list<array<string, string>> */
    private function filas(string $salida): array
    {
        if (! is_file($salida) || ($csv = fopen($salida, 'rb')) === false) {
            return [];
        }

        $filas = [];
        $cabecera = fgetcsv($csv, escape: '');
        while ($cabecera === self::COLUMNAS && ($fila = fgetcsv($csv, escape: '')) !== false) {
            if (count($fila) === count(self::COLUMNAS)) {
                $filas[] = array_combine(self::COLUMNAS, $fila);
            }
        }
        fclose($csv);

        return $filas;
    }

    private function resumen(string $salida, array $casos): void
    {
        // Solo cuenta la última fila de cada ejecución: al reanudar, un error previo queda reemplazado.
        $ultimas = [];
        foreach ($this->filas($salida) as $fila) {
            $ultimas[$fila['caso'].'-'.$fila['repeticion']] = $fila;
        }
        $esperados = array_column($casos, 'esperado', 'id');
        $normalizar = static fn (?string $valor): string => Str::lower(Str::ascii(trim((string) $valor)));

        $campos = array_fill_keys(self::CAMPOS, ['evaluadas' => 0, 'aciertos' => 0, 'vacios' => 0, 'invenciones' => 0]);
        $intereses = ['correctos' => 0, 'devueltos' => 0, 'esperados' => 0];
        $porCaso = $errores = $duraciones = [];
        foreach ($ultimas as $fila) {
            if ($fila['estado'] !== 'ok') {
                $errores[$fila['error']] = ($errores[$fila['error']] ?? 0) + 1;

                continue;
            }
            $esperado = $esperados[(int) $fila['caso']] ?? null;
            if ($esperado === null) {
                continue;
            }
            $duraciones[] = (int) $fila['duracion_ms'];
            $porCaso[$fila['caso']][] = implode('·', array_map(fn (string $campo): string => $fila[$campo], [...self::CAMPOS, 'intereses']));

            foreach (self::CAMPOS as $campo) {
                if (! array_key_exists($campo, $esperado)) {
                    continue;
                }
                $valor = $esperado[$campo] === null ? '' : (string) $esperado[$campo];
                $campos[$campo]['evaluadas']++;
                $campos[$campo]['aciertos'] += $normalizar($valor) === $normalizar($fila[$campo]) ? 1 : 0;
                if ($valor === '') {
                    $campos[$campo]['vacios']++;
                    $campos[$campo]['invenciones'] += $fila[$campo] === '' ? 0 : 1;
                }
            }

            if (array_key_exists('intereses', $esperado)) {
                $obtenidos = $fila['intereses'] === '' ? [] : array_map($normalizar, explode(' | ', $fila['intereses']));
                $buscados = array_map($normalizar, $esperado['intereses']);
                $intereses['correctos'] += count(array_intersect($obtenidos, $buscados));
                $intereses['devueltos'] += count($obtenidos);
                $intereses['esperados'] += count($buscados);
            }
        }

        $porcentaje = static fn (int $parte, int $total): string => $total === 0 ? '—' : number_format(100 * $parte / $total, 1, ',', '').' %';
        $this->newLine();
        $this->table(
            ['Campo', 'Evaluadas', 'Exactitud', 'Debía abstenerse', 'Abstención correcta', 'Invenciones'],
            array_map(fn (string $campo, array $c): array => [
                $campo, $c['evaluadas'], $porcentaje($c['aciertos'], $c['evaluadas']), $c['vacios'],
                $porcentaje($c['vacios'] - $c['invenciones'], $c['vacios']), $c['invenciones'],
            ], array_keys($campos), $campos),
        );

        $repetidos = array_filter($porCaso, fn (array $resultados): bool => count($resultados) > 1);
        $consistentes = count(array_filter($repetidos, fn (array $resultados): bool => count(array_unique($resultados)) === 1));
        sort($duraciones);
        $mediana = $duraciones === [] ? null : ($duraciones[intdiv(count($duraciones) - 1, 2)] + $duraciones[intdiv(count($duraciones), 2)]) / 2;

        $this->table(['Métrica', 'Valor'], [
            ['Precisión de intereses', $porcentaje($intereses['correctos'], $intereses['devueltos'])],
            ['Exhaustividad de intereses', $porcentaje($intereses['correctos'], $intereses['esperados'])],
            ['Consistencia (casos repetidos idénticos)', $repetidos === [] ? '—' : "$consistentes de ".count($repetidos)],
            ['Ejecuciones válidas', count($duraciones)],
            ['Errores del modelo', $errores === [] ? 0 : implode(', ', array_map(fn ($codigo, $n) => "$codigo: $n", array_keys($errores), $errores))],
            ['Mediana de la llamada', $mediana === null ? '—' : number_format($mediana / 1000, 2, ',', '').' s'],
        ]);
    }
}
