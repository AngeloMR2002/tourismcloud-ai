<?php

namespace App\Modules\GeneracionItinerarios\Services;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

final class ConfiguracionLLMService
{
    private const PROVEEDORES = ['gemini', 'openai'];

    public function __construct(private readonly SolicitudIARepository $repositorio) {}

    /** @return array{gemini: list<string>, openai: list<string>} Modelos autorizados por proveedor. */
    public function opciones(): array
    {
        $opciones = [];
        foreach (self::PROVEEDORES as $proveedor) {
            $lista = trim((string) config("ia.$proveedor.modelos_autorizados"));
            $modelos = explode(',', $lista === '' ? (string) config("ia.$proveedor.modelo") : $lista);
            $opciones[$proveedor] = array_values(array_unique(array_filter(array_map('trim', $modelos), fn (string $modelo): bool => $modelo !== '')));
        }

        return $opciones;
    }

    /** @return array{proveedor: string, respaldo: string|null, modelos: array{gemini: string|null, openai: string|null}} */
    public function obtener(): array
    {
        try {
            $guardada = $this->repositorio->obtenerConfiguracionLLM();
        } catch (RuntimeException|HttpClientException) {
            throw new LLMException('selector', 'configuracion_no_disponible', permiteRespaldo: false);
        }

        if ($guardada === null) {
            $modelos = [];
            foreach ($this->opciones() as $proveedor => $opciones) {
                $modelo = trim((string) config("ia.$proveedor.modelo"));
                $modelos[$proveedor] = in_array($modelo, $opciones, true) ? $modelo : ($opciones[0] ?? null);
            }

            return [
                'proveedor' => config('ia.proveedor'),
                'respaldo' => config('ia.respaldo') ?: null,
                'modelos' => $modelos,
            ];
        }

        $validador = $this->validador($guardada);
        if ($validador->fails()) {
            throw new LLMException('selector', 'configuracion_invalida', permiteRespaldo: false);
        }

        return $validador->validated();
    }

    /** @return array{proveedor: string, respaldo: string|null, modelos: array{gemini: string|null, openai: string|null}} */
    public function guardar(array $entrada): array
    {
        $datos = $this->validador($entrada)->validate();
        try {
            $this->repositorio->guardarConfiguracionLLM($datos);
        } catch (RuntimeException|HttpClientException) {
            throw new LLMException('selector', 'configuracion_no_disponible', permiteRespaldo: false);
        }

        return $datos;
    }

    private function validador(array $entrada): \Illuminate\Validation\Validator
    {
        $opciones = $this->opciones();

        return Validator::make($entrada, [
            'proveedor' => ['required', 'string', Rule::in(self::PROVEEDORES)],
            'respaldo' => ['present', 'nullable', 'string', 'different:proveedor', Rule::in(self::PROVEEDORES)],
            'modelos' => ['required', 'array:gemini,openai'],
            'modelos.gemini' => ['present', 'nullable', 'required_if:proveedor,gemini', 'required_if:respaldo,gemini', 'string', Rule::in($opciones['gemini'])],
            'modelos.openai' => ['present', 'nullable', 'required_if:proveedor,openai', 'required_if:respaldo,openai', 'string', Rule::in($opciones['openai'])],
        ], [
            'proveedor.in' => 'Selecciona Gemini u OpenAI como proveedor principal.',
            'respaldo.different' => 'El proveedor de respaldo debe ser distinto del principal.',
            'modelos.*.in' => 'El modelo seleccionado no está autorizado.',
            'modelos.*.required_if' => 'Selecciona un modelo autorizado para el proveedor habilitado.',
        ]);
    }
}
