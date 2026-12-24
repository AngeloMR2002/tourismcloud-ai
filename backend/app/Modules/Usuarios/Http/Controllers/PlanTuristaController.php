<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Services\CuotaSemanalIA;
use App\Modules\Usuarios\Models\Usuario;
use App\Modules\Usuarios\Services\SuscripcionesMercadoPago;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * «Mi plan» del turista: uso semanal de los itinerarios con IA y la suscripción al plan Pro con Mercado Pago
 * (el mismo flujo que el plan Pro de las empresas, por S/9.90 al mes).
 */
class PlanTuristaController extends Controller
{
    public function __construct(private readonly SuscripcionesMercadoPago $suscripciones) {}

    /** Al volver de la página de pago, Mercado Pago agrega «preapproval_id»: se sincroniza sin esperar al webhook. */
    public function mostrar(Request $request, CuotaSemanalIA $cuota): View
    {
        $turista = $this->turista($request);
        $retorno = $request->query('preapproval_id');

        if (is_string($retorno) && $retorno === $turista->mp_suscripcion_id) {
            try {
                $actualizado = $this->suscripciones->sincronizar($retorno);
                $turista = $actualizado instanceof Usuario ? $actualizado : $turista;
            } catch (\Throwable $error) {
                Log::warning('No se pudo sincronizar la suscripción al volver del pago.', ['usuario' => $turista->id, 'error' => $error->getMessage()]);
            }
        }

        return view('usuarios.turista.plan', [
            'turista' => $turista,
            'limite' => $cuota->limite($turista),
            'usadas' => $cuota->usadas($turista),
            'restantes' => $cuota->restantes($turista),
            'renovacion' => $cuota->renovacionLegible(),
            'pagoDisponible' => $this->suscripciones->disponible(),
        ]);
    }

    /** Lleva a la página de pago de Mercado Pago para suscribirse al plan Pro. */
    public function suscribir(Request $request): RedirectResponse
    {
        $correo = $request->validate(['correo_pago' => ['required', 'string', 'email', 'max:150']])['correo_pago'];
        $turista = $this->turista($request);

        if ($turista->tieneSuscripcionActiva()) {
            return back()->with('error', __('tourist_plan.already_subscribed'));
        }
        if (! $this->suscripciones->disponible()) {
            return back()->with('error', __('company_plan.payment_unavailable'));
        }

        try {
            return redirect()->away($this->suscripciones->iniciar($turista, $correo, route('turista.plan.mostrar')));
        } catch (\Throwable $error) {
            Log::warning('No se pudo crear la suscripción en Mercado Pago.', ['usuario' => $turista->id, 'error' => $error->getMessage()]);

            return back()->withInput()->with('error', __('company_plan.payment_failed'));
        }
    }

    public function cancelar(Request $request): RedirectResponse
    {
        $turista = $this->turista($request);
        if (! $turista->tieneSuscripcionActiva()) {
            return back()->with('error', __('tourist_plan.no_subscription'));
        }

        try {
            $this->suscripciones->cancelar($turista);
        } catch (\Throwable $error) {
            Log::warning('No se pudo cancelar la suscripción en Mercado Pago.', ['usuario' => $turista->id, 'error' => $error->getMessage()]);

            return back()->with('error', __('company_plan.payment_failed'));
        }

        return back()->with('exito', __('company_plan.cancelled'));
    }

    /** Datos frescos del turista: el plan pudo cambiar por un aviso de Mercado Pago durante la sesión. */
    private function turista(Request $request): Usuario
    {
        return Usuario::query()->findOrFail($request->user()->getAuthIdentifier());
    }
}
