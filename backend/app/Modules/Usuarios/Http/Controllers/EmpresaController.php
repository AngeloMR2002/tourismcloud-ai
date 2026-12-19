<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Modules\Usuarios\Rules\RucValido;
use App\Modules\Usuarios\Services\RegistroEmpresas;
use App\Services\DirectorioEmpresas;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Empresas que usan la plataforma. El administrador de la plataforma las registra (junto con su primer
 * administrador), revisa las que se registran solas (aprobar o rechazar) y las activa o desactiva; una
 * empresa con personal no se elimina.
 */
class EmpresaController extends Controller
{
    public function index(Request $request): View
    {
        $soloSolicitudes = $request->query('estado') === 'pendiente';
        $empresas = Organizacion::query()
            ->when($soloSolicitudes, fn ($consulta) => $consulta->where('estado', 'pendiente'))
            ->with('administradorInicial')
            ->withCount([
                'usuarios',
                'usuarios as administradores_activos_count' => fn ($query) => $query
                    ->where('rol', 'administrador')->where('estado', 'activo'),
            ])
            // Las solicitudes pendientes, primero y por antigüedad: la más antigua espera más.
            ->orderByRaw("estado <> 'pendiente'")
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN created_at END")
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('usuarios.empresas.index', [
            'empresas' => $empresas,
            'soloSolicitudes' => $soloSolicitudes,
            'pendientes' => Organizacion::query()->where('estado', 'pendiente')->count(),
        ]);
    }

    public function create(): View
    {
        return view('usuarios.empresas.create', ['tipos' => Organizacion::TIPOS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['ruc' => RucValido::normalizar($request->input('ruc'))]);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150', Rule::unique('organizaciones', 'nombre')],
            'ruc' => ['required', 'string', new RucValido, Rule::unique('organizaciones', 'ruc')],
            'tipo' => ['required', Rule::in(Organizacion::TIPOS)],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'administrador.nombre' => ['required', 'string', 'max:100'],
            'administrador.apellido' => ['required', 'string', 'max:100'],
            'administrador.email' => ['required', 'string', 'email', 'max:150', Rule::unique('usuarios', 'email')],
            'administrador.password' => ['required', 'string', 'min:8'],
        ]);

        DB::transaction(function () use ($datos): void {
            $empresa = Organizacion::create([
                'nombre' => $datos['nombre'],
                'ruc' => $datos['ruc'],
                'slug' => Organizacion::slugDisponible($datos['nombre']),
                'tipo' => $datos['tipo'],
                'descripcion' => $datos['descripcion'] ?? null,
                'estado' => 'activo',
            ]);

            Usuario::create([
                'organizacion_id' => $empresa->id,
                'nombre' => $datos['administrador']['nombre'],
                'apellido' => $datos['administrador']['apellido'],
                'email' => $datos['administrador']['email'],
                'password' => Hash::make($datos['administrador']['password']),
                'rol' => 'administrador',
                'estado' => 'activo',
            ]);
        });

        app(DirectorioEmpresas::class)->olvidar();

        return redirect()->route('plataforma.empresas.index')->with('exito', __('platform_companies.created'));
    }

    /** Desactivar una empresa corta el acceso de todo su personal sin borrar sus datos. */
    public function toggleEstado(Organizacion $empresa): RedirectResponse
    {
        // Las solicitudes se resuelven con aprobar o rechazar, no activándolas directamente.
        if (! in_array($empresa->estado, ['activo', 'inactivo'], true)) {
            return back()->with('error', __('platform_companies.not_pending'));
        }

        $empresa->update(['estado' => $empresa->estaActiva() ? 'inactivo' : 'activo']);
        app(DirectorioEmpresas::class)->olvidar();

        return back()->with('exito', __($empresa->estaActiva() ? 'platform_companies.activated' : 'platform_companies.deactivated'));
    }

    /**
     * Plan de la empresa. El Pro se activa a mano tras recibir el pago (Yape o transferencia) y vence en la
     * fecha indicada; activarlo atiende la solicitud pendiente. Volver a Gratis no desactiva a nadie.
     */
    public function plan(Request $request, Organizacion $empresa): RedirectResponse
    {
        $datos = $request->validate([
            'plan' => ['required', Rule::in(Organizacion::PLANES)],
            // Con Gratis la fecha se ignora: el formulario la envía igual.
            'plan_vence_el' => ['exclude_unless:plan,pro', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $pro = $datos['plan'] === 'pro';
        $empresa->update([
            'plan' => $datos['plan'],
            'plan_vence_el' => $pro ? $datos['plan_vence_el'] : null,
            'pro_solicitado_at' => $pro ? null : $empresa->pro_solicitado_at,
        ]);

        return back()->with('exito', __('company_plan.updated'));
    }

    /** Solo se aprueba una solicitud pendiente cuyo administrador ya confirmó el correo. */
    public function aprobar(Request $request, Organizacion $empresa, RegistroEmpresas $registro): RedirectResponse
    {
        if (! $empresa->estaPendiente()) {
            return back()->with('error', __('platform_companies.not_pending'));
        }
        if ($empresa->administradorInicial?->email_verified_at === null) {
            return back()->with('error', __('platform_companies.email_not_confirmed'));
        }

        $avisada = $registro->aprobar($empresa, $request->user());

        return back()->with('exito', __('platform_companies.approved'))
            ->with($avisada ? [] : ['error' => __('platform_companies.mail_failed')]);
    }

    public function rechazar(Request $request, Organizacion $empresa, RegistroEmpresas $registro): RedirectResponse
    {
        if (! $empresa->estaPendiente()) {
            return back()->with('error', __('platform_companies.not_pending'));
        }

        $motivo = $request->validate(['motivo_rechazo' => ['required', 'string', 'min:10', 'max:500']])['motivo_rechazo'];
        $avisada = $registro->rechazar($empresa, $request->user(), $motivo);

        return back()->with('exito', __('platform_companies.rejected'))
            ->with($avisada ? [] : ['error' => __('platform_companies.mail_failed')]);
    }
}
