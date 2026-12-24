@extends('layouts.auth')

@section('content')
<main class="relative mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 py-5 sm:px-6 sm:py-7">
    @include('usuarios.registro-empresa._cabecera')

    <div class="flex flex-1 items-center justify-center py-8 sm:py-12">
        <section class="w-full max-w-[40rem] rounded-3xl border border-slate-200 bg-white p-6 shadow-[0_16px_50px_rgba(16,47,46,.07)] sm:p-9" aria-labelledby="registro-empresa-titulo">
            <p class="text-xs font-bold uppercase tracking-[.14em] text-primary-500">{{ __('company_registration.kicker') }}</p>
            <h1 id="registro-empresa-titulo" class="mt-2 font-display text-3xl font-bold tracking-tight text-slate-900">{{ __('company_registration.title') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('company_registration.intro') }}</p>

            <form method="POST" action="{{ route('empresa.registro.post') }}" class="mt-6 space-y-6">
                @csrf
                {{-- Campo trampa: invisible para las personas; los bots suelen rellenarlo. --}}
                <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
                    <label for="registro-sitio-web">{{ __('company_registration.honeypot') }}</label>
                    <input id="registro-sitio-web" name="sitio_web" type="text" tabindex="-1" autocomplete="off" value="">
                </div>

                <fieldset class="space-y-4">
                    <legend class="text-sm font-bold text-slate-900">{{ __('company_registration.company_section') }}</legend>
                    <div>
                        <label for="registro-empresa-nombre" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('company_registration.company_name') }}</label>
                        <input id="registro-empresa-nombre" name="empresa_nombre" type="text" autocomplete="organization" value="{{ old('empresa_nombre') }}" required maxlength="150" autofocus class="tc-input h-12 w-full">
                        @error('empresa_nombre') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="registro-ruc" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('company_registration.ruc') }}</label>
                        <input id="registro-ruc" name="ruc" type="text" inputmode="numeric" value="{{ old('ruc') }}" required maxlength="13" pattern="[0-9 \-]{11,13}" aria-describedby="registro-ruc-ayuda" class="tc-input h-12 w-full">
                        <p id="registro-ruc-ayuda" class="mt-1.5 text-xs text-slate-500">{{ __('company_registration.ruc_hint') }}</p>
                        @error('ruc') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="registro-tipo" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('company_registration.type') }}</label>
                        <select id="registro-tipo" name="tipo" required class="tc-input h-12 w-full">
                            @foreach($tipos as $tipo)
                                <option value="{{ $tipo }}" @selected(old('tipo', 'agencia_viajes') === $tipo)>{{ __('platform_companies.types.'.$tipo) }}</option>
                            @endforeach
                        </select>
                        @error('tipo') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="registro-descripcion" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('company_registration.description') }}</label>
                        <textarea id="registro-descripcion" name="descripcion" rows="3" maxlength="2000" class="tc-input w-full">{{ old('descripcion') }}</textarea>
                        @error('descripcion') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="registro-whatsapp" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('company_registration.whatsapp') }}</label>
                        <input id="registro-whatsapp" name="whatsapp" type="tel" autocomplete="tel" value="{{ old('whatsapp') }}" maxlength="25" aria-describedby="registro-whatsapp-ayuda" class="tc-input h-12 w-full">
                        <p id="registro-whatsapp-ayuda" class="mt-1.5 text-xs text-slate-500">{{ __('company_registration.whatsapp_hint') }}</p>
                        @error('whatsapp') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </fieldset>

                <fieldset class="space-y-4 border-t border-slate-100 pt-6">
                    <legend class="text-sm font-bold text-slate-900">{{ __('company_registration.admin_section') }}</legend>
                    <p class="text-xs text-slate-500">{{ __('company_registration.admin_hint') }}</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="registro-nombre" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('auth.first_name') }}</label>
                            <input id="registro-nombre" name="nombre" type="text" autocomplete="given-name" value="{{ old('nombre') }}" required maxlength="100" class="tc-input h-12 w-full">
                            @error('nombre') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="registro-apellido" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('auth.last_name') }}</label>
                            <input id="registro-apellido" name="apellido" type="text" autocomplete="family-name" value="{{ old('apellido') }}" required maxlength="100" class="tc-input h-12 w-full">
                            @error('apellido') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label for="registro-email" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('auth.email') }}</label>
                        <input id="registro-email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required maxlength="150" placeholder="{{ __('auth.email_example') }}" class="tc-input h-12 w-full">
                        @error('email') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="registro-password" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('auth.password') }}</label>
                            <input id="registro-password" name="password" type="password" autocomplete="new-password" required minlength="8" maxlength="72" placeholder="{{ __('auth.min_eight_chars') }}" class="tc-input h-12 w-full">
                            @error('password') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="registro-password-confirmacion" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('auth.confirm_password') }}</label>
                            <input id="registro-password-confirmacion" name="password_confirmation" type="password" autocomplete="new-password" required minlength="8" maxlength="72" placeholder="{{ __('auth.repeat_password') }}" class="tc-input h-12 w-full">
                        </div>
                    </div>
                </fieldset>

                <p class="rounded-xl bg-primary-50 p-3 text-xs leading-5 text-primary-700">{{ __('company_registration.review_steps') }}</p>
                <button type="submit" class="tc-btn tc-btn-primary min-h-12 w-full justify-center">{{ __('company_registration.submit') }}</button>
            </form>

            <p class="mt-6 border-t border-slate-100 pt-5 text-center text-sm text-slate-600">{{ __('company_registration.have_account') }} <a href="{{ route('login') }}" class="font-semibold text-[#16734f] hover:underline">{{ __('auth.sign_in') }}</a></p>
        </section>
    </div>
</main>
@endsection
