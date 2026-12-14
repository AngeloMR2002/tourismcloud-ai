<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Http\Requests\ConfiguracionEmpresaRequest;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Services\GuardarConfiguracionEmpresa;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Configuración del portal de una empresa: el administrador de la empresa edita la suya en
 * /admin/empresa; el administrador de la plataforma edita cualquiera, incluido su slug.
 */
class ConfiguracionEmpresaController extends Controller
{
    public function __construct(private readonly GuardarConfiguracionEmpresa $guardar) {}

    public function editarPropia(Request $request): View
    {
        return $this->formulario(Organizacion::query()->findOrFail($request->user()->organizacion_id), route('admin.empresa.actualizar'));
    }

    public function actualizarPropia(ConfiguracionEmpresaRequest $request): RedirectResponse
    {
        $this->guardar->guardar($request->empresa(), $request->validated(), $request->file('logo'), $request->boolean('quitar_logo'));

        return redirect()->route('admin.empresa.editar')->with('exito', __('company_settings.saved'));
    }

    public function editar(Organizacion $empresa): View
    {
        return $this->formulario($empresa, route('plataforma.empresas.actualizar', $empresa));
    }

    public function actualizar(ConfiguracionEmpresaRequest $request, Organizacion $empresa): RedirectResponse
    {
        $this->guardar->guardar($empresa, $request->validated(), $request->file('logo'), $request->boolean('quitar_logo'));

        return redirect()->route('plataforma.empresas.index')->with('exito', __('company_settings.saved'));
    }

    private function formulario(Organizacion $empresa, string $accion): View
    {
        return view('usuarios.empresas.configuracion', [
            'empresa' => $empresa,
            'accion' => $accion,
            'editaSlug' => request()->user()->isAdministradorPlataforma(),
            'idiomas' => Organizacion::IDIOMAS,
        ]);
    }
}
