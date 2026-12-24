<?php

namespace App\Modules\Usuarios\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        // Si lo desactivaron (a él o a su empresa) mientras tenía sesión abierta, lo sacamos
        if ($user->estado !== 'activo' || ! $user->perteneceAEmpresaActiva()) {
            $mensaje = $user->estado !== 'activo' ? __('auth.account_inactive') : __('auth.company_inactive');
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => $mensaje]);
        }

        if (! in_array($user->rol, $roles, true)) {
            abort(403, __('auth.access_forbidden'));
        }

        return $next($request);
    }
}
