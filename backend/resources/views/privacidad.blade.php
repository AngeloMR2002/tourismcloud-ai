@extends('layouts.app', ['title' => __('privacy.page_title')])

@section('content')
    @php
        // Contacto: el remitente de los correos del servicio; el valor por defecto de Laravel no es un contacto real.
        $correoContacto = (string) config('mail.from.address');
        $hayContacto = filter_var($correoContacto, FILTER_VALIDATE_EMAIL) && ! str_ends_with($correoContacto, '@example.com');
        $secciones = [
            ['titulo' => 'collected_title', 'lista' => 'collected_items', 'nota' => 'cookies_text'],
            ['titulo' => 'use_title', 'lista' => 'use_items', 'nota' => 'use_no_sale'],
        ];
    @endphp

    <div class="tc-workspace max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <header class="tc-page-heading">
            <p class="tc-section-kicker">{{ __('privacy.kicker') }}</p>
            <h1 class="text-3xl font-bold text-gray-900">{{ __('privacy.title') }}</h1>
            <p class="mt-2 text-sm text-gray-500">{{ __('privacy.updated') }}</p>
            <p class="mt-4 text-gray-600">{{ __('privacy.intro') }}</p>
        </header>

        <article class="tc-card space-y-8 p-6 sm:p-8 text-gray-700 leading-relaxed">
            <section aria-labelledby="privacidad-responsable">
                <h2 id="privacidad-responsable" class="text-xl font-semibold text-gray-900">{{ __('privacy.controller_title') }}</h2>
                <p class="mt-2">{{ __('privacy.controller_text') }}</p>
                @if($hayContacto)
                    <p class="mt-2">{!! __('privacy.contact', ['email' => '<a class="text-primary-700 underline" href="mailto:'.e($correoContacto).'">'.e($correoContacto).'</a>']) !!}</p>
                @endif
            </section>

            @foreach($secciones as $seccion)
                <section aria-labelledby="privacidad-{{ $seccion['titulo'] }}">
                    <h2 id="privacidad-{{ $seccion['titulo'] }}" class="text-xl font-semibold text-gray-900">{{ __('privacy.'.$seccion['titulo']) }}</h2>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach(__('privacy.'.$seccion['lista']) as $elemento)
                            <li>{{ $elemento }}</li>
                        @endforeach
                    </ul>
                    <p class="mt-3">{{ __('privacy.'.$seccion['nota']) }}</p>
                </section>
            @endforeach

            <section aria-labelledby="privacidad-google">
                <h2 id="privacidad-google" class="text-xl font-semibold text-gray-900">{{ __('privacy.google_title') }}</h2>
                <p class="mt-2">{!! __('privacy.google_text', ['policy' => '<a class="text-primary-700 underline" href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener noreferrer">'.e(__('privacy.google_policy')).'</a>']) !!}</p>
            </section>

            <section aria-labelledby="privacidad-proveedores">
                <h2 id="privacidad-proveedores" class="text-xl font-semibold text-gray-900">{{ __('privacy.processors_title') }}</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach(__('privacy.processors_items') as $elemento)
                        <li>{{ $elemento }}</li>
                    @endforeach
                </ul>
                <p class="mt-3">{{ __('privacy.processors_transfer') }}</p>
            </section>

            <section aria-labelledby="privacidad-conservacion">
                <h2 id="privacidad-conservacion" class="text-xl font-semibold text-gray-900">{{ __('privacy.retention_title') }}</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach(__('privacy.retention_items') as $elemento)
                        <li>{{ $elemento }}</li>
                    @endforeach
                </ul>
            </section>

            <section aria-labelledby="privacidad-derechos">
                <h2 id="privacidad-derechos" class="text-xl font-semibold text-gray-900">{{ __('privacy.rights_title') }}</h2>
                <p class="mt-2">{{ __('privacy.rights_text') }}</p>
                <p class="mt-2">{!! __('privacy.rights_google', ['permissions' => '<a class="text-primary-700 underline" href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer">'.e(__('privacy.rights_google_link')).'</a>']) !!}</p>
            </section>

            <section aria-labelledby="privacidad-cambios">
                <h2 id="privacidad-cambios" class="text-xl font-semibold text-gray-900">{{ __('privacy.changes_title') }}</h2>
                <p class="mt-2">{{ __('privacy.changes_text') }}</p>
            </section>
        </article>
    </div>
@endsection
