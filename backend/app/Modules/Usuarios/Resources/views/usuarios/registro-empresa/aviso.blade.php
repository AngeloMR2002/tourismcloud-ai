@extends('layouts.auth')

@section('content')
<main class="relative mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 py-5 sm:px-6 sm:py-7">
    @include('usuarios.registro-empresa._cabecera')

    <div class="flex flex-1 items-center justify-center py-8 sm:py-12">
        <section class="w-full max-w-[32rem] rounded-3xl border border-slate-200 bg-white p-6 shadow-[0_16px_50px_rgba(16,47,46,.07)] sm:p-9" aria-labelledby="aviso-titulo">
            <h1 id="aviso-titulo" class="font-display text-3xl font-bold tracking-tight text-slate-900">{{ $titulo }}</h1>
            <p class="mt-4 text-sm leading-6 text-slate-600">{{ $mensaje }}</p>
            @if($fallo)
                <p role="alert" class="mt-4 rounded-xl border border-amber-100 bg-amber-50 p-3 text-sm text-amber-800">{{ __('company_registration.sent_failed') }}</p>
            @endif
            @if($reenviar)
                <p class="mt-4 text-sm text-slate-500">{{ __('company_registration.sent_spam') }}
                    <a href="{{ route('empresa.registro.reenviar') }}" class="font-semibold text-[#16734f] hover:underline">{{ __('company_registration.resend_link') }}</a>
                </p>
            @endif
            <a href="{{ route('login') }}" class="tc-btn tc-btn-primary mt-6 min-h-12 w-full justify-center">{{ __('auth.sign_in') }}</a>
        </section>
    </div>
</main>
@endsection
