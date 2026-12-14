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

    <div class="tc-card border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tc-table min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.company') }}</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.type') }}</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.staff') }}</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.status') }}</th>
                        <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">{{ __('platform_companies.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($empresas as $empresa)
                        <tr>
                            <td class="px-6 py-4">
                                <div class="text-sm font-semibold text-gray-900">{{ $empresa->nombre }}</div>
                                <div class="text-xs text-gray-500">/e/{{ $empresa->slug }}</div>
                                @if($empresa->descripcion)
                                    <div class="text-xs text-gray-500 line-clamp-1">{{ $empresa->descripcion }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600">{{ __('platform_companies.types.'.$empresa->tipo) }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600">
                                {{ trans_choice('platform_companies.users_count', $empresa->usuarios_count, ['count' => $empresa->usuarios_count]) }}
                                @if($empresa->administradores_activos_count === 0)
                                    <div class="text-xs text-amber-700">{{ __('platform_companies.no_active_admin') }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <span class="px-2.5 py-1 rounded-full text-xs font-medium {{ $empresa->estado === 'activo' ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'bg-gray-100 text-gray-600 border border-gray-200' }}">
                                    {{ __('admin_users.statuses.'.$empresa->estado) }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                <a href="{{ route('plataforma.empresas.editar', $empresa) }}" class="tc-btn-outline mr-2">{{ __('admin_users.edit') }}</a>
                                <form method="POST" action="{{ route('plataforma.empresas.toggle-estado', $empresa) }}" class="inline-block"
                                      onsubmit="return confirm(@js(__($empresa->estado === 'activo' ? 'platform_companies.deactivate_confirm' : 'platform_companies.activate_confirm')));">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="{{ $empresa->estado === 'activo' ? 'tc-btn-danger' : 'tc-btn-outline' }}">
                                        {{ __($empresa->estado === 'activo' ? 'admin_users.deactivate' : 'admin_users.activate') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-500">{{ __('platform_companies.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6">{{ $empresas->links() }}</div>
</div>
@endsection
