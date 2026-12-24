<?php

namespace App\Modules\Recomendaciones\Http\Controllers;

use App\Modules\Recomendaciones\Services\RecomendacionService;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

#[Group('Recomendaciones', 'Ordenación de atractivos y actividades según intereses y presupuesto.', weight: 2)]
final class RecomendacionController
{
    /**
     * Ordenar candidatos por intereses y presupuesto.
     *
     * Recibe los candidatos que backend obtiene del catálogo y devuelve, por grupo, los que coinciden con los
     * intereses (más coincidencias primero) y luego los que entran en el presupuesto. No consulta otros servicios.
     */
    #[BodyParameter('categorias', 'Nombres o IDs de las categorías de interés del turista.', required: true, type: 'list<string>', example: ['1', '2'])]
    #[BodyParameter('presupuesto', 'Presupuesto máximo por visita, o null si no hay.', required: true, type: 'float|null', example: 100)]
    #[BodyParameter('atractivos', 'Candidatos: {id, nombre, costo, categorias: [{id, nombre}]}.', required: true, type: 'list<object>', example: [['id' => '9', 'nombre' => 'Bosque', 'costo' => 10, 'categorias' => [['id' => '1', 'nombre' => 'Naturaleza']]]])]
    #[BodyParameter('actividades', 'Candidatos con la misma forma que atractivos.', required: true, type: 'list<object>', example: [])]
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
