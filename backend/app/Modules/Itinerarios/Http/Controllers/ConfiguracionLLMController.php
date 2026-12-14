<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Services\ClienteIA;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ConfiguracionLLMController
{
    private const RUTA = '/api/ia/admin/configuracion';

    public function editar(ClienteIA $ia): View
    {
        $respuesta = $ia->enviar('GET', self::RUTA);

        return view('itinerarios::configuracion-ia', [
            'configuracion' => $respuesta['data'] ?? null,
            'modelos' => $respuesta['modelos_autorizados'],
        ]);
    }

    public function guardar(Request $request, ClienteIA $ia): RedirectResponse
    {
        $ia->enviar('POST', self::RUTA, $request->only(['proveedor', 'respaldo', 'modelos']));

        return redirect()->route('plataforma.ia.configuracion.editar')->with('exito', 'La configuración de IA se guardó.');
    }
}
