<?php

namespace App\Modules\Itinerarios\Services;

use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Protege la generación con IA, la operación más costosa del sistema (proveedor LLM de pago y hasta
 * 90 s de proceso ocupado):
 *
 * - Una sola generación en curso por turista, también desde varias pestañas. El bloqueo se libera al
 *   terminar o, si el proceso se interrumpe, a los 120 s.
 * - La cuota semanal del plan del turista (CuotaSemanalIA); solo cuenta la generación que termina bien.
 * - Un número máximo de generaciones por minuto y por hora.
 *
 * Todo se comprueba antes de llamar a ai-service: una petición rechazada no consume nada.
 */
final class LimiteGeneracionIA
{
    private const SEGUNDOS_BLOQUEO = 120;

    public function __construct(private readonly CuotaSemanalIA $cuota) {}

    /**
     * @template T
     *
     * @param  callable(): T  $generar
     * @return T
     *
     * @throws ValidationException Si el turista ya tiene una generación en curso o superó su límite.
     */
    public function ejecutar(Usuario $turista, callable $generar): mixed
    {
        $usuarioId = (string) $turista->getKey();
        $bloqueo = Cache::lock('ia-generacion:en-curso:'.$usuarioId, self::SEGUNDOS_BLOQUEO);
        if (! $bloqueo->get()) {
            Log::warning('Generación con IA rechazada: el turista ya tiene una en curso.');
            throw ValidationException::withMessages([
                'generacion' => 'Ya estamos generando tu propuesta. Espera a que termine antes de pedir otra.',
            ]);
        }

        try {
            // Dentro del bloqueo: dos pestañas no pueden usar a la vez la última generación de la semana.
            if ($this->cuota->restantes($turista) === 0) {
                Log::info('Generación con IA rechazada: cuota semanal agotada.', ['plan' => $turista->planVigente()]);
                throw ValidationException::withMessages([
                    'generacion' => __('tourist_plan.quota_reached', [
                        'limite' => $this->cuota->limite($turista),
                        'fecha' => $this->cuota->renovacionLegible(),
                    ]),
                ]);
            }

            $ventanas = [
                'ia-generacion:minuto:'.$usuarioId => [config('services.ai.generaciones_por_minuto', 3), 60],
                'ia-generacion:hora:'.$usuarioId => [config('services.ai.generaciones_por_hora', 20), 3600],
            ];

            foreach ($ventanas as $clave => [$maximo, $segundos]) {
                if (RateLimiter::tooManyAttempts($clave, max(1, (int) $maximo))) {
                    Log::warning('Generación con IA rechazada: límite de generaciones alcanzado.', ['ventana_segundos' => $segundos]);
                    throw ValidationException::withMessages([
                        'generacion' => 'Alcanzaste el límite de propuestas generadas. Podrás pedir otra en '
                            .RateLimiter::availableIn($clave).' segundos.',
                    ]);
                }
            }

            foreach ($ventanas as $clave => [, $segundos]) {
                RateLimiter::hit($clave, $segundos);
            }

            $resultado = $generar();
            $this->cuota->registrar($turista);

            return $resultado;
        } finally {
            $bloqueo->release();
        }
    }
}
