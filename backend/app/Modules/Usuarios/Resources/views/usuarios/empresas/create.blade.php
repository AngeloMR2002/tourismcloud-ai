@extends('layouts.app')

@section('content')
<div class="tc-workspace max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="tc-page-heading">
        <div class="flex items-center gap-3">
            <a href="{{ route('plataforma.empresas.index') }}" class="p-2 bg-white border border-gray-200 rounded-lg text-gray-500 hover:text-[#16734f] hover:bg-gray-50 transition-colors" aria-label="{{ __('platform_companies.back') }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ __('platform_companies.create_title') }}</h1>
                <p class="text-sm text-gray-500">{{ __('platform_companies.create_subtitle') }}</p>
            </div>
        </div>
    </div>

    <form action="{{ route('plataforma.empresas.store') }}" method="POST" class="space-y-6">
        @csrf

        <div class="tc-card border border-gray-100 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('platform_companies.company_data') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="nombre" class="block text-sm font-medium text-gray-700 mb-1">{{ __('platform_companies.name') }} <span class="text-red-500">*</span></label>
                    <input id="nombre" type="text" name="nombre" value="{{ old('nombre') }}" required maxlength="150" class="tc-input">
                    @error('nombre') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="ruc" class="block text-sm font-medium text-gray-700 mb-1">{{ __('company_registration.ruc') }} <span class="text-red-500">*</span></label>
                    <input id="ruc" type="text" name="ruc" inputmode="numeric" value="{{ old('ruc') }}" required maxlength="13" class="tc-input">
                    <p class="text-xs text-gray-500 mt-1">{{ __('company_registration.ruc_hint') }}</p>
                    @error('ruc') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="tipo" class="block text-sm font-medium text-gray-700 mb-1">{{ __('platform_companies.type') }} <span class="text-red-500">*</span></label>
                    <select id="tipo" name="tipo" required class="tc-select">
                        @foreach($tipos as $tipo)
                            <option value="{{ $tipo }}" @selected(old('tipo') === $tipo)>{{ __('platform_companies.types.'.$tipo) }}</option>
                        @endforeach
                    </select>
                    @error('tipo') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="md:col-span-2">
                    <label for="descripcion" class="block text-sm font-medium text-gray-700 mb-1">{{ __('platform_companies.description') }}</label>
                    <textarea id="descripcion" name="descripcion" rows="3" maxlength="2000" class="tc-input">{{ old('descripcion') }}</textarea>
                    @error('descripcion') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="tc-card border border-gray-100 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-gray-900">{{ __('platform_companies.first_admin') }}</h2>
            <p class="text-sm text-gray-500 mb-4">{{ __('platform_companies.first_admin_hint') }}</p>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                @foreach(['nombre' => 'first_name', 'apellido' => 'last_name'] as $campo => $etiqueta)
                    <div>
                        <label for="administrador_{{ $campo }}" class="block text-sm font-medium text-gray-700 mb-1">{{ __('admin_users.'.$etiqueta) }} <span class="text-red-500">*</span></label>
                        <input id="administrador_{{ $campo }}" type="text" name="administrador[{{ $campo }}]" value="{{ old('administrador.'.$campo) }}" required maxlength="100" class="tc-input">
                        @error('administrador.'.$campo) <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                @endforeach
                <div>
                    <label for="administrador_email" class="block text-sm font-medium text-gray-700 mb-1">{{ __('admin_users.email') }} <span class="text-red-500">*</span></label>
                    <input id="administrador_email" type="email" name="administrador[email]" value="{{ old('administrador.email') }}" required maxlength="150" class="tc-input">
                    @error('administrador.email') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="administrador_password" class="block text-sm font-medium text-gray-700 mb-1">{{ __('admin_users.password') }} <span class="text-red-500">*</span></label>
                    <input id="administrador_password" type="password" name="administrador[password]" required minlength="8" class="tc-input">
                    @error('administrador.password') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('plataforma.empresas.index') }}" class="tc-btn-outline">{{ __('admin_users.cancel') }}</a>
            <button type="submit" class="tc-btn-primary">{{ __('platform_companies.save') }}</button>
        </div>
    </form>
</div>
@endsection
