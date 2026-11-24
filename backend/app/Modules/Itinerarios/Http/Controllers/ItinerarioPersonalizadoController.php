<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Modules\Itinerarios\Services\AceptarPropuestaIA;
use App\Modules\Itinerarios\Services\ClientePropuestasIA;
use App\Services\CatalogoRemoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ItinerarioPersonalizadoController
{
    public function index(Request $request, CatalogoRemoto $catalogo, ClientePropuestasIA $ia, ?string $propuesta = null): View
    {
        $propuestas = $request->session()->get($this->clave($request), []);
        $seleccion = $propuesta === null ? null : ($propuestas[$propuesta] ?? abort(404));
        $destinos = $catalogo->todos('destino', ['activos' => 1])->keyBy('id');
        $categorias = $catalogo->todos('categoria');
        $entidades = [];
        $complementos = null;
        if ($seleccion !== null) {
            $items = collect($seleccion['dias'])->flatMap(fn (array $dia): array => $dia['items']);
            foreach (['atractivo', 'actividad'] as $tipo) {
                $entidades[$tipo] = $catalogo->porIds($tipo, $items->where('entidad_tipo', $tipo)->pluck('entidad_id'));
            }

            try {
                $complementos = $ia->enviar($request, 'GET', '/api/ia/itinerarios/propuestas/'.$propuesta.'/establecimientos')['data'] ?? null;
            } catch (HttpExceptionInterface $error) {
                if ($error->getStatusCode() !== 503) {
                    throw $error;
                }
            }
        }

        return view('itinerarios::personalizado', compact('destinos', 'categorias', 'propuestas', 'seleccion', 'propuesta', 'entidades', 'complementos'));
    }

    public function generar(Request $request, ClientePropuestasIA $ia): RedirectResponse
    {
        $datos = $request->validate([
            'destino_id' => ['nullable', 'integer', 'min:1'],
            'fecha_inicio' => ['nullable', 'string'],
            'fecha_fin' => ['nullable', 'string'],
            'presupuesto_maximo' => ['nullable', 'numeric'],
            'jornada_preferida' => ['nullable', 'string'],
            'categorias_interes' => ['sometimes', 'array', 'list'],
            'categorias_interes.*' => ['required', 'integer', 'min:1'],
            'indicaciones' => ['nullable', 'string', 'max:2000'],
        ]);
        $datos = array_filter($datos, static fn ($valor): bool => $valor !== null);
        if (isset($datos['destino_id'])) {
            $datos['destino_id'] = (int) $datos['destino_id'];
        }
        if (isset($datos['categorias_interes'])) {
            $datos['categorias_interes'] = array_map('intval', $datos['categorias_interes']);
        }

        $respuesta = $ia->enviar($request, 'POST', '/api/ia/itinerarios/generar', $datos);
        $id = $respuesta['solicitud_id'] ?? '';
        $resultado = $respuesta['resultado'] ?? null;
        abort_unless(is_string($id) && Str::isUuid($id) && is_array($resultado) && is_array($resultado['dias'] ?? null), 503);

        $clave = $this->clave($request);
        $propuestas = $request->session()->get($clave, []);
        $request->session()->put($clave, [$id => $resultado] + $propuestas);

        return redirect()->route('itinerarios.personalizado')->withInput($request->except('_token'));
    }

    public function confirmar(Request $request, string $propuesta, AceptarPropuestaIA $aceptacion): RedirectResponse
    {
        $clave = $this->clave($request).'.'.$propuesta;
        abort_unless($request->session()->has($clave), 404);
        $datos = $request->validate([
            'costos_estimados' => ['sometimes', 'array', 'list'],
            'costos_estimados.*' => ['required', 'array:numero_dia,numero_visita,costo_estimado'],
            'costos_estimados.*.numero_dia' => ['required', 'integer', 'min:1'],
            'costos_estimados.*.numero_visita' => ['required', 'integer', 'min:1'],
            'costos_estimados.*.costo_estimado' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ]);
        $request->merge([
            'aceptada' => true,
            'costos_estimados' => array_map(fn (array $costo): array => array_replace($costo, [
                'numero_dia' => (int) $costo['numero_dia'],
                'numero_visita' => (int) $costo['numero_visita'],
            ]), $datos['costos_estimados'] ?? []),
        ]);
        $itinerario = $aceptacion->aceptar($request, $propuesta);
        $request->session()->forget($clave);

        $destino = config('itinerary.itinerarios_remotos')
            ? redirect()->route('itinerarios.show', ['itinerario' => $itinerario['data']['id']])
            : redirect()->route('itinerarios.index');

        return $destino->with('exito', 'El itinerario personalizado se guardó.');
    }

    public function descartar(Request $request, string $propuesta): RedirectResponse
    {
        $request->session()->forget($this->clave($request).'.'.$propuesta);

        return redirect()->route('itinerarios.personalizado');
    }

    private function clave(Request $request): string
    {
        return 'propuestas_ia.'.$request->user()->getAuthIdentifier();
    }
}
