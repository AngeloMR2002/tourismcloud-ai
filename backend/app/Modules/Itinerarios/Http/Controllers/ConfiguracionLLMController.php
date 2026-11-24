<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Modules\Itinerarios\Services\ClientePropuestasIA;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ConfiguracionLLMController
{
    private const RUTA = '/api/ia/admin/configuracion';

    public function editar(Request $request, ClientePropuestasIA $ia): View
    {
        $respuesta = $ia->enviar($request, 'GET', self::RUTA);

        return view('itinerarios::configuracion-ia', [
            'configuracion' => $respuesta['data'] ?? null,
            'modelos' => $respuesta['modelos_autorizados'],
        ]);
    }

    public function guardar(Request $request, ClientePropuestasIA $ia): RedirectResponse
    {
        $ia->enviar($request, 'POST', self::RUTA, $request->only(['proveedor', 'respaldo', 'modelos']));

        return redirect()->route('admin.ia.configuracion.editar')->with('exito', 'La configuración de IA se guardó.');
    }
}
