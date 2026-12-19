@extends('layouts.app')

@section('content')
<div class="tc-workspace max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="tc-page-heading flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ __('company_settings.title') }}</h1>
            <p class="text-sm text-gray-500">{{ __('company_settings.subtitle') }}</p>
        </div>
        @if($empresa->estado === 'activo')
            <a href="{{ route('portal.inicio', ['empresa' => $empresa->slug]) }}" class="tc-btn-outline shrink-0" target="_blank" rel="noopener">{{ __('company_settings.view_portal') }} <span aria-hidden="true">↗</span></a>
        @endif
    </div>

    @include('usuarios.empresas._plan')

    @unless($editable)
        <p class="mb-6 rounded-xl border border-amber-100 bg-amber-50 p-4 text-sm text-amber-800">{{ __('company_settings.pro_only') }}</p>
    @endunless

    <form action="{{ $accion }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')
        <fieldset @disabled(! $editable) class="space-y-6">

        <div class="tc-card border border-gray-100 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('company_settings.identity') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="nombre" class="block text-sm font-medium text-gray-700 mb-1">{{ __('platform_companies.name') }} <span class="text-red-500">*</span></label>
                    <input id="nombre" type="text" name="nombre" value="{{ old('nombre', $empresa->nombre) }}" required maxlength="150" class="tc-input">
                    @error('nombre') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="slug" class="block text-sm font-medium text-gray-700 mb-1">{{ __('company_settings.address') }}</label>
                    @if($editaSlug)
                        <div class="flex items-center gap-1">
                            <span class="text-sm text-gray-500">/e/</span>
                            <input id="slug" type="text" name="slug" value="{{ old('slug', $empresa->slug) }}" required maxlength="60" class="tc-input" pattern="[a-z0-9]([a-z0-9\-]*[a-z0-9])?">
                        </div>
                        <p class="text-xs text-amber-700 mt-1">{{ __('company_settings.slug_warning') }}</p>
                        @error('slug') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    @else
                        <p id="slug" class="tc-input bg-gray-50 text-gray-600">/e/{{ $empresa->slug }}</p>
                        <p class="text-xs text-gray-500 mt-1">{{ __('company_settings.slug_locked') }}</p>
                    @endif
                </div>
                <div>
                    <label for="ruc" class="block text-sm font-medium text-gray-700 mb-1">{{ __('company_registration.ruc') }}</label>
                    @if($editaSlug)
                        <input id="ruc" type="text" name="ruc" inputmode="numeric" value="{{ old('ruc', $empresa->ruc) }}" maxlength="13" class="tc-input">
                        <p class="text-xs text-gray-500 mt-1">{{ __('company_registration.ruc_hint') }}</p>
                        @error('ruc') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    @else
                        <p id="ruc" class="tc-input bg-gray-50 text-gray-600">{{ $empresa->ruc ?? '—' }}</p>
                        <p class="text-xs text-gray-500 mt-1">{{ __($empresa->ruc ? 'company_settings.ruc_locked' : 'company_settings.ruc_missing') }}</p>
                    @endif
                </div>
                <div class="md:col-span-2">
                    <label for="descripcion" class="block text-sm font-medium text-gray-700 mb-1">{{ __('platform_companies.description') }}</label>
                    <textarea id="descripcion" name="descripcion" rows="3" maxlength="2000" class="tc-input">{{ old('descripcion', $empresa->descripcion) }}</textarea>
                    @error('descripcion') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="tc-card border border-gray-100 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('company_settings.appearance') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="logo" class="block text-sm font-medium text-gray-700 mb-1">{{ __('company_settings.logo') }}</label>
                    @if($empresa->logo_ruta)
                        <img src="{{ route('portal.logo', ['empresa' => $empresa->slug, 'v' => substr(hash('sha256', $empresa->logo_ruta), 0, 12)]) }}" alt="{{ __('portal.logo_alt', ['company' => $empresa->nombre]) }}" class="mb-3 h-16 w-16 rounded-xl bg-white object-contain p-1 ring-1 ring-gray-100">
                        <label class="mb-2 flex items-center gap-2 text-sm text-gray-600">
                            <input type="checkbox" name="quitar_logo" value="1" @checked(old('quitar_logo'))> {{ __('company_settings.remove_logo') }}
                        </label>
                    @endif
                    <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                    <p class="text-xs text-gray-500 mt-1">{{ __('company_settings.logo_hint') }}</p>
                    @error('logo') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="color_primario" class="block text-sm font-medium text-gray-700 mb-1">{{ __('company_settings.color') }}</label>
                    <div class="flex items-center gap-3">
                        <input type="color" aria-label="{{ __('company_settings.color') }}" value="{{ old('color_primario', $empresa->color_primario ?? \App\Services\EmpresaPortal::COLOR_PREDETERMINADO) }}"
                               class="h-10 w-14 cursor-pointer rounded border border-gray-200"
                               oninput="document.getElementById('color_primario').value = this.value">
                        <input id="color_primario" type="text" name="color_primario" value="{{ old('color_primario', $empresa->color_primario) }}" maxlength="7" placeholder="#16734f" class="tc-input">
                    </div>
                    <p class="text-xs text-gray-500 mt-1">{{ __('company_settings.color_hint') }}</p>
                    @error('color_primario') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="idioma" class="block text-sm font-medium text-gray-700 mb-1">{{ __('company_settings.language') }}</label>
                    <select id="idioma" name="idioma" class="tc-select">
                        @foreach($idiomas as $idioma)
                            <option value="{{ $idioma }}" @selected(old('idioma', $empresa->idioma) === $idioma)>{{ __('company_settings.languages.'.$idioma) }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">{{ __('company_settings.language_hint') }}</p>
                    @error('idioma') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="tc-card border border-gray-100 p-6 sm:p-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('company_settings.contact') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="whatsapp" class="block text-sm font-medium text-gray-700 mb-1">WhatsApp</label>
                    <input id="whatsapp" type="tel" name="whatsapp" value="{{ old('whatsapp', $empresa->whatsapp) }}" maxlength="20" placeholder="+51 943 000 000" class="tc-input">
                    <p class="text-xs text-gray-500 mt-1">{{ __('company_settings.whatsapp_hint') }}</p>
                    @error('whatsapp') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="correo_contacto" class="block text-sm font-medium text-gray-700 mb-1">{{ __('company_settings.email') }}</label>
                    <input id="correo_contacto" type="email" name="correo_contacto" value="{{ old('correo_contacto', $empresa->correo_contacto) }}" maxlength="150" class="tc-input">
                    @error('correo_contacto') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        </fieldset>

        @if($editable)
            <div class="flex justify-end">
                <button type="submit" class="tc-btn-primary">{{ __('company_settings.save') }}</button>
            </div>
        @endif
    </form>
</div>
@endsection
