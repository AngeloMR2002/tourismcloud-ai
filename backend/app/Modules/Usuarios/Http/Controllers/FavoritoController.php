<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Models\Favorito;
use App\Modules\Usuarios\Services\FavoritoCatalogo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FavoritoController extends Controller
{
    public function __construct(private FavoritoCatalogo $catalogo) {}

    public function index(Request $request): View
    {
        $this->usuarioActivo($request);
        $datos = $request->validate(['tipo' => ['nullable', Rule::in(FavoritoCatalogo::TIPOS)]]);
        $favoritos = Favorito::query()->where('usuario_id', $request->user()->id)
            ->when($datos['tipo'] ?? null, fn (Builder $q, string $tipo) => $q->where('tipo', $tipo))->latest('id')->get();
        foreach ($favoritos->groupBy('tipo') as $tipo => $grupo) {
            $recursos = $this->catalogo->recursos($tipo, $grupo->pluck('recurso_id'));
            foreach ($grupo as $favorito) {
                $favorito->setRelation('recurso', $recursos->get($favorito->recurso_id));
            }
        }
        $visibles = $favoritos->filter(fn ($favorito) => $favorito->recurso !== null)->values();
        $pagina = max(1, (int) $request->query('page', 1));
        $favoritos = new LengthAwarePaginator($visibles->forPage($pagina, 12)->values(), $visibles->count(), 12, $pagina, ['path' => route('favoritos.index'), 'query' => $request->except('page')]);

        return view('usuarios::favoritos.index', compact('favoritos'));
    }

    public function show(Request $request, string $tipo, int $id): View
    {
        $this->usuarioActivo($request);
        $recurso = $this->catalogo->obtener($tipo, $id);

        return view('usuarios::favoritos.confirmar', compact('tipo', 'recurso'));
    }

    public function store(Request $request, string $tipo, int $id): JsonResponse|RedirectResponse
    {
        $this->usuarioActivo($request);
        $this->catalogo->obtener($tipo, $id);
        Favorito::firstOrCreate(['usuario_id' => $request->user()->id, 'tipo' => $tipo, 'recurso_id' => $id]);

        return $request->expectsJson()
            ? response()->json(['saved' => true, 'message' => __('favorites.saved')])
            : redirect()->route('favoritos.index')->with('exito', __('favorites.saved'));
    }

    public function destroy(Request $request, string $tipo, int $id): JsonResponse|RedirectResponse
    {
        $this->usuarioActivo($request);
        abort_unless(in_array($tipo, FavoritoCatalogo::TIPOS, true), 404);
        Favorito::where('usuario_id', $request->user()->id)->where('tipo', $tipo)->where('recurso_id', $id)->delete();

        return $request->expectsJson()
            ? response()->json(['saved' => false, 'message' => __('favorites.removed')])
            : redirect()->route('favoritos.index')->with('exito', __('favorites.removed'));
    }

    private function usuarioActivo(Request $request): void
    {
        abort_unless($request->user()?->estado === 'activo', 403, __('favorites.account_inactive'));
    }
}
