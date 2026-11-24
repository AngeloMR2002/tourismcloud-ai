<?php

namespace App\Modules\GeneracionItinerarios\Http\Controllers;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use App\Modules\GeneracionItinerarios\Services\ConfiguracionLLMService;
use App\Modules\GeneracionItinerarios\Services\ContextoTuristicoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ConfiguracionLLMController
{
    public function __construct(
        private readonly ContextoTuristicoService $identidad,
        private readonly ConfiguracionLLMService $configuracion,
    ) {}

    public function mostrar(Request $request): JsonResponse
    {
        $this->identidad->verificarAdministrador($request);
        try {
            $datos = $this->configuracion->obtener();
        } catch (LLMException $error) {
            if ($error->motivo !== 'configuracion_invalida') {
                abort(503, 'No se pudo leer la configuración de IA.');
            }

            $datos = null;
        }

        return response()->json(['data' => $datos, 'modelos_autorizados' => $this->configuracion->opciones()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function guardar(Request $request): JsonResponse
    {
        $this->identidad->verificarAdministrador($request);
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
