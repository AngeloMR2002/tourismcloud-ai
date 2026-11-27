<?php

namespace App\Modules\GeneracionItinerarios\Services;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Ejecuta una llamada a otro servicio con reintentos y circuit breaker.
 *
 * - Reintentos: solo en consultas (GET/HEAD), ante fallos de conexión o respuestas 502/503/504, con espera
 *   exponencial y variación aleatoria. No se reintenta un tiempo de espera agotado: multiplicaría la espera.
 *   La función $intento se vuelve a invocar en cada intento, de modo que firma un token nuevo (los tokens
 *   son de un solo uso y reenviar el mismo sería rechazado).
 * - Circuit breaker: tras varios fallos seguidos de infraestructura (conexión, 502, 504) deja de llamar al
 *   servicio durante un tiempo y falla al instante. Los 503 no cuentan: algunos servicios los usan como
 *   respuesta de negocio (p. ej. ai-service sin proveedor LLM configurado).
 *
 * Un circuito abierto o un fallo de conexión se notifican con ConnectionException, la misma excepción que
 * ya manejan los clientes, así que cada uno conserva su respuesta 503 habitual.
 */
final class LlamadaServicio
{
    private const METODOS_REINTENTABLES = ['GET', 'HEAD'];

    private const ESTADOS_REINTENTABLES = [502, 503, 504];

    private const ESTADOS_DE_INFRAESTRUCTURA = [502, 504];

    /**
     * @param  callable(): Response  $intento  Firma y envía la petición.
     *
     * @throws ConnectionException
     */
    public static function ejecutar(string $servicio, string $metodo, callable $intento): Response
    {
        $config = self::configuracion();
        $clave = 'circuito:'.$servicio;
        $estado = Cache::get($clave, ['fallos' => 0, 'abierto_hasta' => 0]);

        if ($estado['abierto_hasta'] > now()->getTimestamp()) {
            throw new ConnectionException("Circuito abierto para {$servicio}.");
        }

        $intentos = in_array(strtoupper($metodo), self::METODOS_REINTENTABLES, true) ? $config['intentos'] : 1;

        for ($numero = 1; ; $numero++) {
            $error = null;
            $respuesta = null;

            try {
                $respuesta = $intento();
            } catch (ConnectionException|TransferException $excepcion) {
                $error = $excepcion;
            }

            $transitorio = $error !== null
                ? ! self::esTiempoAgotado($error)
                : in_array($respuesta->status(), self::ESTADOS_REINTENTABLES, true);

            if (! $transitorio || $numero >= $intentos) {
                break;
            }

            Sleep::for(self::espera($numero, $config['espera_base_ms']))->milliseconds();
        }

        $falloDeInfraestructura = $error !== null
            || in_array($respuesta->status(), self::ESTADOS_DE_INFRAESTRUCTURA, true);
        self::registrarResultado($servicio, $clave, $estado, $falloDeInfraestructura, $config);

        if ($error !== null) {
            throw $error instanceof ConnectionException ? $error : new ConnectionException($error->getMessage(), 0, $error);
        }

        return $respuesta;
    }

    /** @param  array{fallos: int, abierto_hasta: int}  $estado */
    private static function registrarResultado(string $servicio, string $clave, array $estado, bool $fallo, array $config): void
    {
        if (! $fallo) {
            if ($estado['fallos'] > 0) {
                Cache::forget($clave);
                if ($estado['fallos'] >= $config['umbral']) {
                    Log::info('Circuito cerrado: el servicio volvió a responder.', ['servicio_remoto' => $servicio]);
                }
            }

            return;
        }

        $estado['fallos']++;
        if ($estado['fallos'] >= $config['umbral']) {
            $estado['abierto_hasta'] = now()->getTimestamp() + $config['apertura_segundos'];
            Log::warning('Circuito abierto: se suspenden las llamadas al servicio.', [
                'servicio_remoto' => $servicio,
                'fallos_seguidos' => $estado['fallos'],
                'segundos' => $config['apertura_segundos'],
            ]);
        }

        Cache::put($clave, $estado, now()->addMinutes(10));
    }

    private static function esTiempoAgotado(Throwable $error): bool
    {
        $mensaje = strtolower($error->getMessage());

        return str_contains($mensaje, 'curl error 28') || str_contains($mensaje, 'timed out');
    }

    private static function espera(int $numero, int $base): int
    {
        return $base * (2 ** ($numero - 1)) + random_int(0, $base);
    }

    /** @return array{intentos: int, espera_base_ms: int, umbral: int, apertura_segundos: int} */
    private static function configuracion(): array
    {
        $config = config('services.resiliencia', []);

        return [
            'intentos' => max(1, (int) ($config['intentos'] ?? 3)),
            'espera_base_ms' => max(0, (int) ($config['espera_base_ms'] ?? 100)),
            'umbral' => max(1, (int) ($config['umbral'] ?? 5)),
            'apertura_segundos' => max(1, (int) ($config['apertura_segundos'] ?? 30)),
        ];
    }
}
