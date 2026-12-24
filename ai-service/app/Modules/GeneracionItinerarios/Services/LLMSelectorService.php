<?php

namespace App\Modules\GeneracionItinerarios\Services;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use App\Modules\GeneracionItinerarios\Providers\GeminiProvider;
use App\Modules\GeneracionItinerarios\Providers\OpenAIProvider;
use App\Modules\GeneracionItinerarios\Providers\ProveedorLLM;

final class LLMSelectorService
{
    public function __construct(
        private readonly ConfiguracionLLMService $configuracion,
    ) {}

    /** @return array{proveedor: string, resultado: array<string, mixed>} */
    public function generar(string $instrucciones, array $contexto, ?HistorialGeneracion $historial = null): array
    {
        $configuracion = $this->configuracion->obtener();
        $principal = $configuracion['proveedor'];
        $respaldo = $configuracion['respaldo'];
        $proveedores = [
            'gemini' => new GeminiProvider($configuracion['modelos']['gemini']),
            'openai' => new OpenAIProvider($configuracion['modelos']['openai']),
        ];
        if (! is_string($principal) || ! isset($proveedores[$principal])
            || ($respaldo !== null && (! is_string($respaldo) || ! isset($proveedores[$respaldo])))) {
            throw new LLMException('selector', 'configuracion_invalida', permiteRespaldo: false);
        }

        try {
            $resultado = $this->intentar($proveedores[$principal], $configuracion['modelos'][$principal], $instrucciones, $contexto, $historial, false);

            return ['proveedor' => $principal, 'resultado' => $resultado];
        } catch (LLMException $error) {
            if (! $error->permiteRespaldo || $respaldo === null || $respaldo === '' || $respaldo === $principal) {
                throw $error;
            }
        }

        try {
            return ['proveedor' => $respaldo, 'resultado' => $this->intentar(
                $proveedores[$respaldo], $configuracion['modelos'][$respaldo], $instrucciones, $contexto, $historial, true,
            )];
        } catch (LLMException $error) {
            // Un respaldo habilitado pero sin clave o sin modelo equivale a uno que no responde: sin esta regla,
            // un fallo pasajero del principal terminaría en 503 aunque el formulario permita una propuesta.
            if (! $error->permiteRespaldo && $error->motivo !== 'sin_configuracion') {
                throw $error;
            }

            throw new LLMException($error->proveedor, $error->motivo, permiteRespaldo: true, permiteAlternativaDeterminista: true);
        }
    }

    private function intentar(ProveedorLLM $proveedor, ?string $modelo, string $instrucciones, array $contexto, ?HistorialGeneracion $historial, bool $respaldo): array
    {
        $inicio = hrtime(true);
        $codigo = null;
        try {
            return $proveedor->generar($instrucciones, $contexto);
        } catch (LLMException $error) {
            $codigo = $error->motivo;

            throw $error;
        } catch (\Throwable $error) {
            $codigo = 'error_interno';

            throw $error;
        } finally {
            $historial?->intento($proveedor->nombre(), $modelo, $respaldo, $inicio, $codigo, $proveedor->consumo());
        }
    }
}
