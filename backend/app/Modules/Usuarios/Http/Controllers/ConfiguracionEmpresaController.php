<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Http\Requests\ConfiguracionEmpresaRequest;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Services\GuardarConfiguracionEmpresa;
use App\Modules\Usuarios\Services\SuscripcionesMercadoPago;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Configuración del portal de una empresa: el administrador de la empresa edita la suya en
 * /admin/empresa; el administrador de la plataforma edita cualquiera, incluido su slug.
 */
class ConfiguracionEmpresaController extends Controller
{
    public function __construct(
        private readonly GuardarConfiguracionEmpresa $guardar,
        private readonly SuscripcionesMercadoPago $suscripciones,
    ) {}

    /**
     * Al volver de la página de pago, Mercado Pago agrega «preapproval_id»: se sincroniza enseguida, sin esperar
     * al aviso del webhook. Solo la suscripción de la propia empresa.
     */
    public function editarPropia(Request $request): View
    {
        $empresa = Organizacion::query()->findOrFail($request->user()->organizacion_id);
        $retorno = $request->query('preapproval_id');

        if (is_string($retorno) && $retorno === $empresa->mp_suscripcion_id) {
            try {
                $empresa = $this->suscripciones->sincronizar($retorno) ?? $empresa;
            } catch (\Throwable $error) {
                Log::warning('No se pudo sincronizar la suscripción al volver del pago.', ['organizacion' => $empresa->id, 'error' => $error->getMessage()]);
            }
        }

        return $this->formulario($empresa, route('admin.empresa.actualizar'));
    }

    public function actualizarPropia(ConfiguracionEmpresaRequest $request): RedirectResponse
    {
        $this->guardar->guardar($request->empresa(), $request->validated(), $request->file('logo'), $request->boolean('quitar_logo'));

        return redirect()->route('admin.empresa.editar')->with('exito', __('company_settings.saved'));
    }

    /** Lleva a la página de pago de Mercado Pago para suscribir la empresa al plan Pro. */
    public function suscribir(Request $request): RedirectResponse
    {
        $correo = $request->validate(['correo_pago' => ['required', 'string', 'email', 'max:150']])['correo_pago'];
        $empresa = Organizacion::query()->findOrFail($request->user()->organizacion_id);

        if ($empresa->tieneSuscripcionActiva()) {
            return back()->with('error', __('company_plan.already_subscribed'));
        }
        if (! $this->suscripciones->disponible()) {
            return back()->with('error', __('company_plan.payment_unavailable'));
        }

        try {
            return redirect()->away($this->suscripciones->iniciar($empresa, $correo, route('admin.empresa.editar')));
        } catch (\Throwable $error) {
            Log::warning('No se pudo crear la suscripción en Mercado Pago.', ['organizacion' => $empresa->id, 'error' => $error->getMessage()]);

            return back()->withInput()->with('error', __('company_plan.payment_failed'));
        }
    }

    public function cancelarSuscripcion(Request $request): RedirectResponse
    {
        $empresa = Organizacion::query()->findOrFail($request->user()->organizacion_id);
        if (! $empresa->tieneSuscripcionActiva()) {
            return back()->with('error', __('company_plan.no_subscription'));
        }

        try {
            $this->suscripciones->cancelar($empresa);
        } catch (\Throwable $error) {
            Log::warning('No se pudo cancelar la suscripción en Mercado Pago.', ['organizacion' => $empresa->id, 'error' => $error->getMessage()]);

            return back()->with('error', __('company_plan.payment_failed'));
        }

        return back()->with('exito', __('company_plan.cancelled'));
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
            'editable' => request()->user()->isAdministradorPlataforma() || $empresa->planVigente() === 'pro',
            'idiomas' => Organizacion::IDIOMAS,
            'personalActivo' => $empresa->personalActivo(),
            'pagoDisponible' => $this->suscripciones->disponible(),
        ]);
    }
}
