@extends('layouts.app')

@section('content')
<div class="tc-workspace max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="tc-page-heading flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('platform_companies.title') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('platform_companies.subtitle') }}</p>
        </div>

        <a href="{{ route('plataforma.empresas.create') }}" class="tc-btn-primary shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            {{ __('platform_companies.new_company') }}
        </a>
    </div>

    <nav class="mb-4 flex gap-2" aria-label="{{ __('platform_companies.title') }}">
        <a href="{{ route('plataforma.empresas.index') }}" @class(['tc-btn-outline', 'ring-2 ring-primary-500' => ! $soloSolicitudes]) @if(! $soloSolicitudes) aria-current="page" @endif>{{ __('platform_companies.all') }}</a>
        <a href="{{ route('plataforma.empresas.index', ['estado' => 'pendiente']) }}" @class(['tc-btn-outline', 'ring-2 ring-primary-500' => $soloSolicitudes]) @if($soloSolicitudes) aria-current="page" @endif>
            {{ __('platform_companies.requests') }}
            @if($pendientes > 0)
                <span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">{{ $pendientes }}</span>
            @endif
        </a>
    </nav>

    @error('motivo_rechazo')
        <p role="alert" class="mb-4 rounded-xl border border-red-100 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>
    @enderror

    <div class="tc-card border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tc-table min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.company') }}</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.type') }}</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.staff') }}</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.plan') }}</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.status') }}</th>
                        <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($empresas as $empresa)
                        <tr>
                            <td class="px-6 py-4">
                                <div class="text-sm font-semibold text-gray-900">{{ $empresa->nombre }}</div>
                                <div class="text-xs text-gray-500">/e/{{ $empresa->slug }} · {{ $empresa->ruc ? __('platform_companies.ruc_value', ['ruc' => $empresa->ruc]) : __('platform_companies.no_ruc') }}</div>
                                @if($empresa->descripcion)
                                    <div class="text-xs text-gray-500 {{ $empresa->estaPendiente() ? '' : 'line-clamp-1' }}">{{ $empresa->descripcion }}</div>
                                @endif
                                @if(in_array($empresa->estado, ['pendiente', 'rechazada'], true) && $empresa->administradorInicial)
                                    <div class="mt-1 text-xs text-gray-600">{{ __('platform_companies.requested_by', ['name' => $empresa->administradorInicial->nombre.' '.$empresa->administradorInicial->apellido, 'email' => $empresa->administradorInicial->email]) }}</div>
                                    <div class="text-xs text-gray-500">{{ __('platform_companies.requested_at', ['date' => $empresa->created_at->format('d/m/Y H:i')]) }}</div>
                                @endif
                                @if($empresa->estado === 'rechazada')
                                    <div class="mt-1 text-xs text-red-700">{{ __('platform_companies.rejection_reason', ['reason' => $empresa->motivo_rechazo]) }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600">{{ __('platform_companies.types.'.$empresa->tipo) }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600">
                                {{ trans_choice('platform_companies.users_count', $empresa->usuarios_count, ['count' => $empresa->usuarios_count]) }}
                                @if($empresa->administradores_activos_count === 0)
                                    <div class="text-xs text-amber-700">{{ __('platform_companies.no_active_admin') }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600">
                                <span @class(['font-semibold', 'text-emerald-700' => $empresa->planVigente() === 'pro'])>{{ __('company_plan.plans.'.$empresa->planVigente()) }}</span>
                                @if($empresa->planVigente() === 'pro')
                                    <div class="text-xs text-gray-500">{{ __('company_plan.expires', ['date' => $empresa->plan_vence_el->format('d/m/Y')]) }}</div>
                                @endif
                                @if($empresa->mp_suscripcion_estado)
                                    <div class="text-xs text-gray-500">{{ __('company_plan.subscription') }}: {{ __('company_plan.statuses.'.$empresa->mp_suscripcion_estado) }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <span @class([
                                    'px-2.5 py-1 rounded-full text-xs font-medium border',
                                    'bg-emerald-50 text-emerald-700 border-emerald-100' => $empresa->estado === 'activo',
                                    'bg-amber-50 text-amber-800 border-amber-100' => $empresa->estado === 'pendiente',
                                    'bg-red-50 text-red-700 border-red-100' => $empresa->estado === 'rechazada',
                                    'bg-gray-100 text-gray-600 border-gray-200' => $empresa->estado === 'inactivo',
                                ])>
                                    {{ __('platform_companies.statuses.'.$empresa->estado) }}
                                </span>
                                @if($empresa->estaPendiente())
                                    <div class="mt-1 text-xs {{ $empresa->administradorInicial?->email_verified_at ? 'text-emerald-700' : 'text-amber-700' }}">
                                        {{ __($empresa->administradorInicial?->email_verified_at ? 'platform_companies.email_confirmed' : 'platform_companies.awaiting_email') }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                @if($empresa->estaPendiente())
                                    @if($empresa->administradorInicial?->email_verified_at)
                                        <form method="POST" action="{{ route('plataforma.empresas.aprobar', $empresa) }}" class="inline-block"
                                              onsubmit="return confirm(@js(__('platform_companies.approve_confirm')));">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="tc-btn-primary mr-2">{{ __('platform_companies.approve') }}</button>
                                        </form>
                                    @endif
                                    <details class="mt-2 inline-block text-left align-top">
                                        <summary class="tc-btn-danger cursor-pointer list-none">{{ __('platform_companies.reject') }}</summary>
                                        <form method="POST" action="{{ route('plataforma.empresas.rechazar', $empresa) }}" class="mt-2 w-72 whitespace-normal">
                                            @csrf
                                            @method('PATCH')
                                            <label for="motivo-{{ $empresa->id }}" class="block text-xs font-medium text-gray-700">{{ __('platform_companies.reject_reason') }}</label>
                                            <textarea id="motivo-{{ $empresa->id }}" name="motivo_rechazo" rows="3" required minlength="10" maxlength="500" class="tc-input mt-1 w-full text-sm"></textarea>
                                            <button type="submit" class="tc-btn-danger mt-2">{{ __('platform_companies.reject_submit') }}</button>
                                        </form>
                                    </details>
                                @endif
                                @if(in_array($empresa->estado, ['activo', 'inactivo'], true))
                                <a href="{{ route('plataforma.empresas.editar', $empresa) }}" class="tc-btn-outline mr-2">{{ __('admin_users.edit') }}</a>
                                <form method="POST" action="{{ route('plataforma.empresas.toggle-estado', $empresa) }}" class="inline-block"
                                      onsubmit="return confirm(@js(__($empresa->estado === 'activo' ? 'platform_companies.deactivate_confirm' : 'platform_companies.activate_confirm')));">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="{{ $empresa->estado === 'activo' ? 'tc-btn-danger' : 'tc-btn-outline' }}">
                                        {{ __($empresa->estado === 'activo' ? 'admin_users.deactivate' : 'admin_users.activate') }}
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-sm text-gray-500">{{ __($soloSolicitudes ? 'platform_companies.no_requests' : 'platform_companies.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6">{{ $empresas->links() }}</div>
</div>
@endsection
