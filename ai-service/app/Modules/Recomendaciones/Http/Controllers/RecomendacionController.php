<?php

namespace App\Modules\Recomendaciones\Http\Controllers;

use App\Modules\Recomendaciones\Services\RecomendacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class RecomendacionController
{
    public function __invoke(Request $request, RecomendacionService $servicio): JsonResponse
    {
        // Validate the original JSON so whitespace in catalog names still participates in sorting.
        $entrada = json_decode($request->getContent(), true);
        $datos = Validator::make(is_array($entrada) ? $entrada : [], [
            'categorias' => 'present|array|list',
            'categorias.*' => 'required|string',
            'presupuesto' => 'present|nullable|numeric',
            'atractivos' => 'present|array|list',
            'actividades' => 'present|array|list',
        ] + $this->reglasCandidatos('atractivos') + $this->reglasCandidatos('actividades'))->validate();

        $presupuesto = $datos['presupuesto'] === null ? null : (float) $datos['presupuesto'];

        return response()->json(['data' => [
            'atractivos' => $servicio->rankear($datos['atractivos'], $datos['categorias'], $presupuesto),
            'actividades' => $servicio->rankear($datos['actividades'], $datos['categorias'], $presupuesto),
        ]])->header('Cache-Control', 'private, no-store');
    }

    private function reglasCandidatos(string $grupo): array
    {
        return [
            "$grupo.*" => 'required|array:id,nombre,costo,categorias',
            "$grupo.*.id" => ['required', 'string', 'regex:/\A[1-9][0-9]{0,18}\z/'],
            "$grupo.*.nombre" => 'present|string',
            "$grupo.*.costo" => 'present|numeric',
            "$grupo.*.categorias" => 'present|array|list',
            "$grupo.*.categorias.*" => 'required|array:id,nombre',
            "$grupo.*.categorias.*.id" => 'required|string',
            "$grupo.*.categorias.*.nombre" => 'present|nullable|string',
        ];
    }
}
