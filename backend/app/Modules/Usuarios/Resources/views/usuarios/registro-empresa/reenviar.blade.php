@extends('layouts.auth')

@section('content')
<main class="relative mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 py-5 sm:px-6 sm:py-7">
    @include('usuarios.registro-empresa._cabecera')

    <div class="flex flex-1 items-center justify-center py-8 sm:py-12">
        <section class="w-full max-w-[29rem] rounded-3xl border border-slate-200 bg-white p-6 shadow-[0_16px_50px_rgba(16,47,46,.07)] sm:p-9" aria-labelledby="reenvio-titulo">
            <h1 id="reenvio-titulo" class="font-display text-3xl font-bold tracking-tight text-slate-900">{{ __('company_registration.resend_title') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500">{{ __('company_registration.resend_intro') }}</p>

            @if(session('exito'))
                <div role="status" class="mt-5 rounded-xl border border-emerald-100 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('exito') }}</div>
            @endif

            <form method="POST" action="{{ route('empresa.registro.reenviar.post') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label for="reenvio-email" class="mb-2 block text-sm font-semibold text-slate-700">{{ __('auth.email') }}</label>
                    <input id="reenvio-email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required maxlength="150" class="tc-input h-12 w-full">
                    @error('email') <p role="alert" class="mt-1.5 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="tc-btn tc-btn-primary min-h-12 w-full justify-center">{{ __('company_registration.resend_submit') }}</button>
            </form>
        </section>
    </div>
</main>
@endsection
