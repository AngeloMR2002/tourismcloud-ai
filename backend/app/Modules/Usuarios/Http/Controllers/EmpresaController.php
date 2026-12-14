<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\DirectorioEmpresas;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Empresas que usan la plataforma. Solo el administrador de la plataforma las registra (junto con
 * su primer administrador) y las activa o desactiva; una empresa con personal no se elimina.
 */
class EmpresaController extends Controller
{
    public function index(): View
    {
        $empresas = Organizacion::query()
            ->withCount([
                'usuarios',
                'usuarios as administradores_activos_count' => fn ($query) => $query
                    ->where('rol', 'administrador')->where('estado', 'activo'),
            ])
            ->orderBy('nombre')
            ->paginate(15);

        return view('usuarios.empresas.index', compact('empresas'));
    }

    public function create(): View
    {
        return view('usuarios.empresas.create', ['tipos' => Organizacion::TIPOS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150', Rule::unique('organizaciones', 'nombre')],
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
        $empresa->update(['estado' => $empresa->estaActiva() ? 'inactivo' : 'activo']);
        app(DirectorioEmpresas::class)->olvidar();

        return back()->with('exito', __($empresa->estaActiva() ? 'platform_companies.activated' : 'platform_companies.deactivated'));
    }
}
