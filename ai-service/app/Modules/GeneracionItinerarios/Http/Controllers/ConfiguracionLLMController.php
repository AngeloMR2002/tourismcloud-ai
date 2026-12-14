<?php

namespace App\Modules\GeneracionItinerarios\Http\Controllers;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use App\Modules\GeneracionItinerarios\Services\ConfiguracionLLMService;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** El acceso queda restringido al administrador de la plataforma por el middleware de identidad firmada. */
#[Group('Configuración LLM', 'Proveedor principal, respaldo y modelos autorizados.', weight: 3)]
final class ConfiguracionLLMController
{
    public function __construct(private readonly ConfiguracionLLMService $configuracion) {}

    /**
     * Consultar la configuración de proveedores LLM.
     *
     * Devuelve la configuración guardada (o null si no hay) y los modelos autorizados para cada proveedor.
     * Nunca incluye claves de API.
     */
    public function mostrar(): JsonResponse
    {
        return response()->json(['data' => $this->configuracionVigente(), 'modelos_autorizados' => $this->configuracion->opciones()])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Null si la configuración guardada ya no es válida (por ejemplo, un modelo dejó de estar autorizado).
     *
     * @return array{proveedor: string, respaldo: string|null, modelos: array{gemini: string|null, openai: string|null}}|null
     */
    private function configuracionVigente(): ?array
    {
        try {
            return $this->configuracion->obtener();
        } catch (LLMException $error) {
            if ($error->motivo !== 'configuracion_invalida') {
                abort(503, 'No se pudo leer la configuración de IA.');
            }

            return null;
        }
    }

    /**
     * Guardar la configuración de proveedores LLM.
     *
     * Solo acepta modelos de la lista autorizada (`GEMINI_MODELOS_AUTORIZADOS`, `OPENAI_MODELOS_AUTORIZADOS`).
     * Las claves de API no se envían ni se guardan aquí: se configuran por variables de entorno.
     */
    #[BodyParameter('proveedor', 'Proveedor principal.', required: true, type: 'string', example: 'gemini')]
    #[BodyParameter('respaldo', 'Proveedor de respaldo, distinto del principal, o null.', required: true, type: 'string|null', example: 'openai')]
    #[BodyParameter('modelos', 'Modelo elegido por proveedor; obligatorio para los proveedores habilitados.', required: true, type: 'object', example: ['gemini' => 'gemini-2.5-flash', 'openai' => 'gpt-4.1-mini'])]
    public function guardar(Request $request): JsonResponse
    {
        if (! $request->isJson()) {
            throw ValidationException::withMessages(['cuerpo' => 'Envía la configuración como JSON.']);
        }

        try {
            $datos = $this->configuracion->guardar($request->json()->all());
        } catch (LLMException) {
            abort(503, 'No se pudo guardar la configuración de IA.');
        }

        return response()->json(['data' => $datos])->header('Cache-Control', 'private, no-store');
    }
}
