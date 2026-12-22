<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Http\Requests\ConfiguracionEmpresaRequest;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Services\GuardarConfiguracionEmpresa;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Configuración del portal de la empresa: el administrador edita sus datos, logo, idioma, color y contacto. */
class ConfiguracionEmpresaController extends Controller
{
    public function __construct(private readonly GuardarConfiguracionEmpresa $guardar) {}

    public function editarPropia(Request $request): View
    {
        $empresa = Organizacion::query()->findOrFail($request->user()->organizacion_id);

        return view('usuarios.empresas.configuracion', [
            'empresa' => $empresa,
            'accion' => route('admin.empresa.actualizar'),
            // La dirección del portal no se cambia: rompería los enlaces y códigos QR ya repartidos.
            'editaSlug' => false,
            'editable' => true,
            'idiomas' => Organizacion::IDIOMAS,
        ]);
    }

    public function actualizarPropia(ConfiguracionEmpresaRequest $request): RedirectResponse
    {
        $this->guardar->guardar($request->empresa(), $request->validated(), $request->file('logo'), $request->boolean('quitar_logo'));

        return redirect()->route('admin.empresa.editar')->with('exito', __('company_settings.saved'));
    }
}
