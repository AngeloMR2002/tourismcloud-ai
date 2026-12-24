<?php

namespace App\Modules\GeneracionItinerarios\Services;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class HistorialGeneracion
{
    private int $inicio;

    private int $inicioEtapa;

    private string $etapa = 'registro';

    private array $tiempos = [];

    private array $intentos = [];

    private array $errores = [];

    private array $restricciones = [];

    private string $validacion = 'no_ejecutada';

    private bool $respaldoDeterminista = false;

    public function __construct()
    {
        $this->inicioEtapa = $this->inicio = hrtime(true);
    }

    public function etapa(string $etapa): void
    {
        $ahora = hrtime(true);
        $this->tiempos[$this->etapa] = self::milisegundos($ahora - $this->inicioEtapa);
        $this->etapa = $etapa;
        $this->inicioEtapa = $ahora;
    }

    /** @param  array{entrada: ?int, salida: ?int, razonamiento: ?int}|null  $tokens  null si el proveedor no informó el consumo */
    public function intento(string $proveedor, ?string $modelo, bool $respaldo, int $inicio, ?string $error, ?array $tokens = null): void
    {
        $this->intentos[] = [
            'etapa' => $this->etapa, 'proveedor' => $proveedor, 'modelo' => $modelo,
            'respaldo' => $respaldo, 'duracion_ms' => self::milisegundos(hrtime(true) - $inicio),
            'estado' => $error === null ? 'completado' : 'fallido', 'error' => $error, 'tokens' => $tokens,
        ];
    }

    public function restricciones(array $datos, array $turista, bool $respaldoDeterminista): void
    {
        $preferencias = $turista['preferencias'];
        [$inicio, $fin] = ReglasPlanificacion::jornada($datos, $preferencias, $turista['reglas_composicion']['jornada_predeterminada']);
        $this->restricciones = [
            'destino_id' => $datos['destino_id'],
            'fecha_inicio' => $datos['fecha_inicio'],
            'fecha_fin' => $datos['fecha_fin'],
            'presupuesto_maximo' => $datos['presupuesto_maximo'] ?? $preferencias['presupuesto_max'] ?? null,
            'jornada_preferida' => $datos['jornada_preferida'] ?? null,
            'categorias_interes' => $datos['categorias_interes'] ?? array_column($preferencias['categorias'] ?? [], 'id'),
            'max_visitas_por_dia' => $datos['max_visitas_por_dia'] ?? null,
            'jornada' => ['inicio' => ReglasPlanificacion::hora($inicio), 'fin' => ReglasPlanificacion::hora($fin)],
        ];
        $this->respaldoDeterminista = $respaldoDeterminista;
    }

    public function validacion(string $estado): void
    {
        $this->validacion = $estado;
    }

    public function errorLLM(LLMException $error): void
    {
        $this->errores[] = [
            'etapa' => $this->etapa, 'codigo' => $error->motivo, 'proveedor' => $error->proveedor,
        ];
    }

    public function datos(?Throwable $error = null): array
    {
        $ahora = hrtime(true);
        $errores = $this->errores;
        if ($error !== null) {
            $errores[] = [
                'etapa' => $this->etapa,
                'codigo' => match (true) {
                    $error instanceof ValidationException => 'validacion',
                    $error instanceof HttpExceptionInterface => 'http_'.$error->getStatusCode(),
                    default => 'error_interno',
                },
                'campos' => $error instanceof ValidationException ? array_keys($error->errors()) : [],
            ];
        }

        return [
            'restricciones_interpretadas' => $this->restricciones,
            'intentos_llm' => $this->intentos,
            'tokens_llm' => $this->totalTokens(),
            'respaldo_automatico' => [
                'proveedor' => in_array(true, array_column($this->intentos, 'respaldo'), true),
                'determinista' => $this->respaldoDeterminista,
            ],
            'estado_validacion' => $this->validacion,
            'errores' => $errores,
            'tiempos_ms' => ['total' => self::milisegundos($ahora - $this->inicio)] + $this->tiempos
                + [$this->etapa => self::milisegundos($ahora - $this->inicioEtapa)],
        ];
    }

    /** Oculta correos, teléfonos y credenciales. Se aplica a lo que se guarda y a lo que se envía al modelo. */
    public static function protegerTexto(string $texto): string
    {
        // Las fechas se apartan antes: un rango como «2027-04-10 - 2027-04-12» parece un teléfono de 16 dígitos.
        $fechas = [];
        $texto = preg_replace_callback('/(?<!\d)(?:\d{4}-\d{1,2}-\d{1,2}|\d{1,2}[\/.-]\d{1,2}[\/.-]\d{4})(?!\d)/u', function (array $fecha) use (&$fechas): string {
            $fechas[] = $fecha[0];

            return "\u{E000}".(count($fechas) - 1)."\u{E001}";
        }, $texto) ?? '';

        $texto = preg_replace([
            '/[\w.+%-]+@[\w.-]+\.[a-z]{2,}/iu',
            '/(?<![\w.])\+?\d(?:[ ()-]*\d){8,14}(?![\w.])/u',
            '/\b(?:sk-[a-z0-9_-]{16,}|AIza[a-z0-9_-]{20,}|Bearer\s+[a-z0-9._~-]+)\b/iu',
            '/-----BEGIN [A-Z ]*PRIVATE KEY-----[\s\S]*?-----END [A-Z ]*PRIVATE KEY-----/u',
            '/\b(?:contrase(?:ñ|n)a|password|api[_ -]?key|token)\s*[:=]\s*[^\s,;]+/iu',
        ], '[dato omitido]', $texto) ?? '';

        return preg_replace_callback('/\x{E000}(\d+)\x{E001}/u', fn (array $marca): string => $fechas[(int) $marca[1]], $texto) ?? '';
    }

    public static function protegerTextos(array $datos): array
    {
        return array_map(static fn ($dato) => match (true) {
            is_string($dato) => self::protegerTexto($dato),
            is_array($dato) => self::protegerTextos($dato),
            default => $dato,
        }, $datos);
    }

    /** Suma de las llamadas que informaron consumo; sirve para estimar el costo de cada generación. */
    private function totalTokens(): array
    {
        $total = ['entrada' => 0, 'salida' => 0, 'razonamiento' => 0, 'llamadas_con_consumo' => 0];
        foreach (array_filter(array_column($this->intentos, 'tokens')) as $tokens) {
            foreach (['entrada', 'salida', 'razonamiento'] as $tipo) {
                $total[$tipo] += $tokens[$tipo] ?? 0;
            }
            $total['llamadas_con_consumo']++;
        }

        return $total;
    }

    private static function milisegundos(int $nanosegundos): int
    {
        return (int) round($nanosegundos / 1_000_000);
    }
}
