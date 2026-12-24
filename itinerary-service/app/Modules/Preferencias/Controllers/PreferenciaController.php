<?php

namespace App\Modules\Preferencias\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Itinerarios\Services\ComponerItinerario;
use App\Modules\Preferencias\Http\Requests\GuardarPreferenciaRequest;
use App\Modules\Preferencias\Models\PreferenciaTurista;
use App\Modules\Preferencias\Resources\PreferenciaResource;
use App\Modules\Preferencias\Services\ConsultaPreferencias;
use App\Modules\Preferencias\Services\EscrituraPreferencias;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

#[Group('Preferencias', 'Presupuesto, días, horario preferido e intereses del turista.', weight: 3)]
class PreferenciaController extends Controller
{
    public function __construct(
        private readonly ConsultaPreferencias $consultas,
        private readonly EscrituraPreferencias $escrituras,
    ) {}

    /**
     * Consultar la preferencia del turista.
     */
    public function mia(Request $request): JsonResponse
    {
        $preferencia = $this->preferenciaPropia($request);

        return $preferencia === null
            ? response()->json(['data' => null])
            : (new PreferenciaResource($preferencia))->response();
    }

    /**
     * Obtener el contexto para generar un itinerario con IA.
     *
     * Preferencias guardadas y reglas de composición que backend envía a ai-service dentro del cuerpo firmado.
     */
    public function contextoGeneracion(Request $request): JsonResponse
    {
        $preferencia = $this->preferenciaPropia($request);

        return response()->json(['data' => [
            'preferencias' => $preferencia === null ? null : new PreferenciaResource($preferencia),
            'reglas_composicion' => ComponerItinerario::REGLAS,
        ]]);
    }

    private function preferenciaPropia(Request $request): ?PreferenciaTurista
    {
        $identidad = $this->identidad($request);
        $preferencias = PreferenciaTurista::query()->where('turista_id', $identidad->identificador)->get();

        return $this->consultas->hidratar($preferencias, $identidad)->first();
    }

    /**
     * Guardar la preferencia del turista.
     */
    public function guardarMia(GuardarPreferenciaRequest $request): JsonResponse
    {
        return $this->guardar($request);
    }

    /**
     * Listar preferencias (administración).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $preferencias = $this->administrables($request)->orderBy('id')->get();

        return PreferenciaResource::collection($this->consultas->hidratar($preferencias, $this->identidad($request)));
    }

    /**
     * Consultar una preferencia (administración).
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $preferencia = $this->administrables($request)->findOrFail($this->validarId($id));
        $this->consultas->hidratar($preferencia->newCollection([$preferencia]), $this->identidad($request));

        return (new PreferenciaResource($preferencia))->response();
    }

    /**
     * Crear una preferencia (administración).
     */
    public function store(GuardarPreferenciaRequest $request): JsonResponse
    {
        return $this->guardar($request);
    }

    /**
     * Actualizar una preferencia (administración).
     */
    public function update(GuardarPreferenciaRequest $request, string $id): JsonResponse
    {
        $id = $this->validarId($id);
        $this->administrables($request)->findOrFail($id);

        return $this->guardar($request, $id);
    }

    /**
     * Eliminar una preferencia (administración).
     */
    public function destroy(Request $request, string $id): Response
    {
        abort_unless($this->administrables($request)->whereKey($this->validarId($id))->delete() === 1, 404);

        return response()->noContent();
    }

    /**
     * Consultar tendencias recientes de preferencias (proveedor).
     */
    public function recientes(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->consultas->recientes($this->identidad($request))]);
    }

    private function guardar(GuardarPreferenciaRequest $request, ?string $id = null): JsonResponse
    {
        $preferencia = $this->escrituras->guardar($request->validated(), $this->identidad($request), $id);

        return (new PreferenciaResource($preferencia))->response()->setStatusCode($preferencia->wasRecentlyCreated ? 201 : 200);
    }

    /** @return Builder<PreferenciaTurista> */
    private function administrables(Request $request): Builder
    {
        return PreferenciaTurista::query()->deEmpresa($this->identidad($request)->organizacion);
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        return $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
    }

    private function validarId(string $id): string
    {
        abort_if(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false, 404);

        return $id;
    }
}
