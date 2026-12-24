<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Http\Requests\RegistroEmpresaRequest;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Modules\Usuarios\Services\RegistroEmpresas;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registro público de empresas: formulario, aviso de correo enviado, confirmación del correo y reenvío del
 * enlace. Las respuestas no revelan si un correo ya tiene cuenta ni si tiene una solicitud pendiente.
 */
class RegistroEmpresaController extends Controller
{
    /** Envíos de correo permitidos por dirección cada 15 minutos (registro y reenvío juntos). */
    private const int ENVIOS_POR_CORREO = 3;

    public function __construct(private readonly RegistroEmpresas $registro) {}

    public function mostrar(): View
    {
        return view('usuarios.registro-empresa.formulario', ['tipos' => Organizacion::TIPOS]);
    }

    public function registrar(RegistroEmpresaRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        $email = $datos['email'];

        // Campo trampa: un bot lo rellena; se responde igual que a una persona, sin crear nada.
        if (filled($request->input('sitio_web'))) {
            Log::warning('Registro de empresa descartado por el campo trampa.', ['ip' => $request->ip()]);

            return $this->avisoDeEnvio($email, enviado: true);
        }

        $this->limitarEnviosAlCorreo($email);
        $enviado = $this->registro->registrar($datos, app()->getLocale());

        return $this->avisoDeEnvio($email, $enviado);
    }

    public function enviada(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('registro_correo')) {
            return redirect()->route('empresa.registro');
        }

        return view('usuarios.registro-empresa.aviso', [
            'titulo' => __('company_registration.sent_title'),
            'mensaje' => __('company_registration.sent_body', ['email' => $request->session()->get('registro_correo')]),
            'fallo' => $request->session()->get('registro_fallo', false),
            'reenviar' => true,
        ]);
    }

    public function formularioReenvio(): View
    {
        return view('usuarios.registro-empresa.reenviar');
    }

    public function reenviar(Request $request): RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'string', 'email', 'max:150']])['email'];
        $this->limitarEnviosAlCorreo($email);
        $this->registro->reenviarVerificacion($email);

        return back()->with('exito', __('company_registration.resend_done'));
    }

    /** Enlace del correo: firma relativa válida, sin caducar, y ligado al correo actual de la cuenta. */
    public function verificar(Request $request, Usuario $usuario, string $hash): View
    {
        $valido = $request->hasValidRelativeSignature()
            && hash_equals(sha1(Str::lower($usuario->email)), $hash)
            && $usuario->isAdministrador();

        if (! $valido) {
            return view('usuarios.registro-empresa.aviso', [
                'titulo' => __('company_registration.resend_title'),
                'mensaje' => __('company_registration.link_invalid'),
                'fallo' => false,
                'reenviar' => true,
            ]);
        }

        $this->registro->confirmarCorreo($usuario);

        return view('usuarios.registro-empresa.aviso', [
            'titulo' => __('company_registration.verified_title'),
            'mensaje' => __('company_registration.verified_body', ['company' => $usuario->organizacion?->nombre]),
            'fallo' => false,
            'reenviar' => false,
        ]);
    }

    private function avisoDeEnvio(string $email, bool $enviado): RedirectResponse
    {
        return redirect()->route('empresa.registro.enviada')
            ->with('registro_correo', $email)
            ->with('registro_fallo', ! $enviado);
    }

    /** @throws ValidationException */
    private function limitarEnviosAlCorreo(string $email): void
    {
        $clave = 'registro-empresa:correo:'.sha1(Str::lower($email));
        if (RateLimiter::tooManyAttempts($clave, self::ENVIOS_POR_CORREO)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($clave)]),
            ]);
        }
        RateLimiter::hit($clave, 900);
    }
}
