<?php

namespace App\Http\Middleware;

use App\Modules\Usuarios\Models\Usuario;
use App\Services\DirectorioEmpresas;
use App\Services\EmpresaPortal;
use App\Services\PortalActual;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Determina la empresa de la petición. En /e/{slug} es la de la URL (404 si no existe o está desactivada)
 * y se recuerda en la sesión; en el resto de páginas, ver empresaFueraDelPortal(). Fija el parámetro
 * {empresa} por defecto para que route('catalogo.…') apunte siempre a un portal, y comparte la marca (ver marca()).
 */
final class ResolverPortal
{
    public const string CLAVE_SESION = 'portal_empresa_id';

    /** Valor del parámetro cuando no hay ninguna empresa: las rutas del portal responden 404. */
    private const string SIN_EMPRESA = 'sin-empresa';

    public function __construct(
        private readonly DirectorioEmpresas $directorio,
        private readonly PortalActual $portal,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $ruta = $request->route();
        $slug = $ruta?->hasParameter('empresa') ? $ruta->parameter('empresa') : null;

        if (is_string($slug)) {
            $empresa = $this->directorio->porSlug($slug);
            abort_if($empresa === null, 404);
            // Los controladores del catálogo no reciben el slug: sus parámetros siguen siendo los mismos.
            $ruta->forgetParameter('empresa');
            if ($request->hasSession() && $request->session()->get(self::CLAVE_SESION) !== $empresa->id) {
                $request->session()->put(self::CLAVE_SESION, $empresa->id);
            }
            $this->portal->establecer($empresa, desdeUrl: true);
        } else {
            $this->portal->establecer($this->empresaFueraDelPortal($request));
            $empresa = $this->portal->empresa() ?? $this->directorio->porId((int) config('app.empresa_organizacion_id'))
                ?? $this->directorio->activas()->first();
        }

        URL::defaults(['empresa' => $empresa?->slug ?? self::SIN_EMPRESA]);
        View::share('portalEmpresa', $empresa);
        View::share('marcaEmpresa', $this->marca($request, is_string($slug)));

        return $next($request);
    }

    /**
     * Empresa que muestra el encabezado. El portal principal (/) lista todas las empresas, así que lleva la marca
     * de la plataforma. En el resto, la del portal o la del personal; un turista o visitante ve la empresa que
     * eligió, nunca la inicial por defecto: hasta que elige una, ve la marca de la plataforma.
     */
    private function marca(Request $request, bool $enPortal): ?EmpresaPortal
    {
        if ($request->routeIs('inicio')) {
            return null;
        }

        $usuario = $request->user();
        if ($enPortal || ($usuario instanceof Usuario && ! $usuario->isTurista())) {
            return $this->portal->empresa();
        }

        $elegida = $request->hasSession() ? $request->session()->get(self::CLAVE_SESION) : null;

        return is_int($elegida) ? $this->directorio->porId($elegida) : null;
    }

    /**
     * Fuera de /e/{slug}: el personal trabaja con su propia empresa; el administrador de la plataforma, con
     * ninguna (ve todo); el turista y el visitante, con el último portal visitado o la empresa inicial.
     */
    private function empresaFueraDelPortal(Request $request): ?EmpresaPortal
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && ! $usuario->isTurista()) {
            return $usuario->organizacion_id === null ? null : $this->directorio->porId($usuario->organizacion_id);
        }

        $recordada = $request->hasSession() ? $request->session()->get(self::CLAVE_SESION) : null;

        return (is_int($recordada) ? $this->directorio->porId($recordada) : null)
            ?? $this->directorio->porId((int) config('app.empresa_organizacion_id'))
            ?? $this->directorio->activas()->first();
    }
}
