<?php

namespace App\Modules\Usuarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Gestión de usuarios. El administrador de la plataforma ve a todos y asigna cualquier rol; el
 * administrador de una empresa solo ve a su personal y solo crea cuentas de su empresa.
 */
class UsuarioController extends Controller
{
    private const ESTADOS = ['activo', 'inactivo'];

    public function index(Request $request): View
    {
        $actor = $this->actor($request);
        $usuarios = $this->visibles($actor)
            ->with('organizacion:id,nombre')
            ->when($request->filled('q'), function (Builder $query) use ($request) {
                $q = '%'.$request->q.'%';
                $query->where(fn (Builder $w) => $w
                    ->where('nombre', 'ilike', $q)
                    ->orWhere('apellido', 'ilike', $q)
                    ->orWhere('email', 'ilike', $q));
            })
            ->when($request->filled('rol'), fn (Builder $query) => $query->where('rol', $request->rol))
            ->when($request->filled('estado'), fn (Builder $query) => $query->where('estado', $request->estado))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('usuarios.index', [
            'usuarios' => $usuarios,
            'roles' => $this->rolesAsignables($actor),
            'mostrarEmpresa' => $actor->isAdministradorPlataforma(),
        ]);
    }

    public function show(Request $request, Usuario $usuario): View
    {
        $this->autorizar($request, $usuario);
        $organizacion = $usuario->organizacion?->nombre;

        return view('usuarios.show', compact('usuario', 'organizacion'));
    }

    public function create(Request $request): View
    {
        $actor = $this->actor($request);

        return view('usuarios.create', [
            'roles' => $this->rolesAsignables($actor),
            'empresas' => $this->empresasAsignables($actor),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:usuarios'],
            'password' => ['required', 'string', 'min:8'],
            ...$this->reglasRolYEmpresa($actor),
        ], $this->mensajesEmpresa());

        $validated['organizacion_id'] = $this->empresaDestino($actor, $validated);
        $validated['password'] = Hash::make($validated['password']);

        $error = DB::transaction(function () use ($validated): ?string {
            DB::statement('LOCK TABLE usuarios IN SHARE ROW EXCLUSIVE MODE');
            $error = $this->superaLimitePersonal(null, $validated);
            if ($error === null) {
                Usuario::create($validated);
            }

            return $error;
        });

        if ($error !== null) {
            return back()->withInput()->with('error', __($error));
        }

        return redirect()->route('admin.usuarios.index')->with('exito', __('admin_users.created_success'));
    }

    public function edit(Request $request, Usuario $usuario): View
    {
        $actor = $this->autorizar($request, $usuario);

        return view('usuarios.edit', [
            'usuario' => $usuario,
            'roles' => $this->rolesAsignables($actor),
            'empresas' => $this->empresasAsignables($actor),
        ]);
    }

    public function update(Request $request, Usuario $usuario): RedirectResponse
    {
        $actor = $this->autorizar($request, $usuario);
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('usuarios')->ignore($usuario->id)],
            ...$this->reglasRolYEmpresa($actor),
        ], $this->mensajesEmpresa());

        $validated['organizacion_id'] = $this->empresaDestino($actor, $validated);

        // El administrador no puede quitarse a sí mismo el acceso ni cambiarse de empresa
        if ($usuario->is($actor)
            && ($validated['rol'] !== $usuario->rol || $validated['estado'] !== 'activo'
                || $validated['organizacion_id'] !== $usuario->organizacion_id)) {
            return back()->withInput()
                ->with('error', __('admin_users.self_role_error'));
        }

        $error = $this->sinQuitarUltimoAdministrador($usuario, $validated, fn () => $usuario->update($validated));

        if ($error !== null) {
            return back()->withInput()->with('error', __($error));
        }

        return redirect()->route('admin.usuarios.index')->with('exito', __('admin_users.updated_success'));
    }

    public function toggleEstado(Request $request, Usuario $usuario): RedirectResponse
    {
        $actor = $this->autorizar($request, $usuario);

        if ($usuario->is($actor)) {
            return back()->with('error', __('admin_users.self_deactivate_error'));
        }

        $estado = $usuario->estado === 'activo' ? 'inactivo' : 'activo';
        $error = $this->sinQuitarUltimoAdministrador(
            $usuario,
            ['rol' => $usuario->rol, 'estado' => $estado, 'organizacion_id' => $usuario->organizacion_id],
            fn () => $usuario->update(['estado' => $estado]),
        );

        if ($error !== null) {
            return back()->with('error', __($error));
        }

        return back()->with('exito', __($estado === 'activo' ? 'admin_users.activated_success' : 'admin_users.deactivated_success'));
    }

    public function destroy(Request $request, Usuario $usuario): RedirectResponse
    {
        $actor = $this->autorizar($request, $usuario);

        if ($usuario->is($actor)) {
            return back()->with('error', __('admin_users.self_delete_error'));
        }

        $error = $this->sinQuitarUltimoAdministrador($usuario, null, fn () => $usuario->delete());

        if ($error !== null) {
            return back()->with('error', __($error));
        }

        return redirect()->route('admin.usuarios.index')->with('exito', __('admin_users.deleted_success'));
    }

    private function actor(Request $request): Usuario
    {
        /** @var Usuario */
        return $request->user();
    }

    /** @return Builder<Usuario> */
    private function visibles(Usuario $actor): Builder
    {
        return Usuario::query()->when(
            ! $actor->isAdministradorPlataforma(),
            fn (Builder $query) => $query->where('organizacion_id', $actor->organizacion_id),
        );
    }

    /** Un usuario de otra empresa no existe para el administrador de una empresa. */
    private function autorizar(Request $request, Usuario $usuario): Usuario
    {
        $actor = $this->actor($request);

        abort_unless($actor->isAdministradorPlataforma()
            || ($actor->organizacion_id !== null && $usuario->organizacion_id === $actor->organizacion_id), 404);

        return $actor;
    }

    /** @return list<string> */
    private function rolesAsignables(Usuario $actor): array
    {
        return $actor->isAdministradorPlataforma() ? Usuario::ROLES : Usuario::ROLES_DE_EMPRESA;
    }

    /** @return Collection<int, Organizacion>|null */
    private function empresasAsignables(Usuario $actor): ?Collection
    {
        return $actor->isAdministradorPlataforma()
            ? Organizacion::query()->orderBy('nombre')->get(['id', 'nombre', 'estado'])
            : null;
    }

    /** @return array<string, list<mixed>> */
    private function reglasRolYEmpresa(Usuario $actor): array
    {
        $reglas = [
            'rol' => ['required', Rule::in($this->rolesAsignables($actor))],
            'estado' => ['required', Rule::in(self::ESTADOS)],
        ];

        if ($actor->isAdministradorPlataforma()) {
            $reglas['organizacion_id'] = [
                Rule::requiredIf(fn () => in_array(request('rol'), Usuario::ROLES_DE_EMPRESA, true)),
                Rule::prohibitedIf(fn () => in_array(request('rol'), ['administrador_plataforma', 'turista'], true)),
                'nullable', 'integer', Rule::exists('organizaciones', 'id'),
            ];
        }

        return $reglas;
    }

    /** @return array<string, string> */
    private function mensajesEmpresa(): array
    {
        return [
            'organizacion_id.required' => __('admin_users.company_required'),
            'organizacion_id.prohibited' => __('admin_users.company_not_allowed'),
        ];
    }

    /** @param array<string, mixed> $validated */
    private function empresaDestino(Usuario $actor, array $validated): ?int
    {
        if (! $actor->isAdministradorPlataforma()) {
            return $actor->organizacion_id;
        }

        return in_array($validated['rol'], Usuario::ROLES_DE_EMPRESA, true) ? (int) $validated['organizacion_id'] : null;
    }

    /**
     * Una cuenta que queda activa en una empresa no puede superar el personal activo que admite su plan.
     * Solo cuenta si la persona se suma al personal activo (nueva, reactivada o traída de otra empresa); quien
     * ya estaba activo en la empresa puede seguir editándose aunque la empresa esté por encima del límite.
     * Se llama con la tabla de usuarios bloqueada.
     *
     * @param  array{estado: string, organizacion_id: ?int}  $nuevos
     */
    private function superaLimitePersonal(?Usuario $usuario, array $nuevos): ?string
    {
        $empresaId = $nuevos['organizacion_id'];
        if ($empresaId === null || $nuevos['estado'] !== 'activo') {
            return null;
        }
        if ($usuario !== null && $usuario->estado === 'activo' && $usuario->organizacion_id === $empresaId) {
            return null;
        }

        $empresa = Organizacion::query()->find($empresaId);
        if ($empresa === null || $empresa->personalActivo() < $empresa->limitePersonal()) {
            return null;
        }

        return 'company_plan.staff_limit_reached';
    }

    /**
     * Ejecuta el cambio salvo que deje sin administrador activo a una empresa o a la plataforma, o que
     * supere el personal activo que admite el plan de la empresa.
     * Bloquea la tabla para que dos cambios simultáneos no retiren a la vez a los dos últimos.
     *
     * @param  array{rol: string, estado: string, organizacion_id: ?int}|null  $nuevos  null al eliminar
     */
    private function sinQuitarUltimoAdministrador(Usuario $usuario, ?array $nuevos, callable $cambio): ?string
    {
        return DB::transaction(function () use ($usuario, $nuevos, $cambio): ?string {
            DB::statement('LOCK TABLE usuarios IN SHARE ROW EXCLUSIVE MODE');
            $usuario->refresh();

            $sigueIgual = $nuevos !== null && $nuevos['rol'] === $usuario->rol
                && $nuevos['estado'] === 'activo' && $nuevos['organizacion_id'] === $usuario->organizacion_id;

            if ($usuario->isAdmin() && $usuario->estado === 'activo' && ! $sigueIgual) {
                $hayOtro = Usuario::query()
                    ->whereKeyNot($usuario->getKey())
                    ->where('rol', $usuario->rol)
                    ->where('estado', 'activo')
                    ->when(
                        $usuario->organizacion_id === null,
                        fn (Builder $query) => $query->whereNull('organizacion_id'),
                        fn (Builder $query) => $query->where('organizacion_id', $usuario->organizacion_id),
                    )
                    ->exists();

                if (! $hayOtro) {
                    return $usuario->isAdministradorPlataforma()
                        ? 'admin_users.last_platform_admin_error'
                        : 'admin_users.last_admin_error';
                }
            }

            $error = $nuevos === null ? null : $this->superaLimitePersonal($usuario, $nuevos);
            if ($error !== null) {
                return $error;
            }

            $cambio();

            return null;
        });
    }
}
