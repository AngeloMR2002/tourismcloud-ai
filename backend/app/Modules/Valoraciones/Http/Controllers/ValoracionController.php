<?php

namespace App\Modules\Valoraciones\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Valoraciones\Http\Requests\ValoracionRequest;
use App\Modules\Valoraciones\Services\ClienteCatalogoValoraciones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ValoracionController extends Controller
{
    public function __construct(private readonly ClienteCatalogoValoraciones $cliente) {}

    public function store(ValoracionRequest $request): RedirectResponse
    {
        if ($aviso = $this->cuentaDesactivada($request)) {
            return $aviso;
        }

        try {
            $respuesta = $this->cliente->guardar($request, $request->validated('valorable_type'), (string) $request->validated('valorable_id'), [
                'puntuacion' => (int) $request->validated('puntuacion'), 'comentario' => $request->validated('comentario'),
            ]);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 404) {
                return back()->with('error', __('reviews.target_missing'));
            }

            return $this->fallo($request, $exception);
        }

        return back()->with('exito', __($respuesta['creada'] ? 'reviews.created' : 'reviews.updated'));
    }

    public function destroy(Request $request, string $valoracion): RedirectResponse
    {
        if ($aviso = $this->cuentaDesactivada($request)) {
            return $aviso;
        }

        try {
            $this->cliente->eliminar($request, $valoracion);
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return back()->with('exito', __('reviews.deleted'));
    }

    /** Una cuenta desactivada con la sesión abierta vuelve a la página del lugar con un aviso, no a un 403. */
    private function cuentaDesactivada(Request $request): ?RedirectResponse
    {
        return $request->user()?->estado === 'activo'
            ? null
            : back()->withInput($request->except('_token', '_method'))->with('error', __('reviews.account_inactive'));
    }

    private function fallo(Request $request, HttpException $exception): RedirectResponse
    {
        if (! in_array($exception->getStatusCode(), [502, 503], true)) {
            throw $exception;
        }

        return back()->withInput($request->except('_token', '_method'))->withErrors(['catalogo' => __('reviews.catalog_unavailable')]);
    }
}
