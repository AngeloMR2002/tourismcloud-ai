@extends('layouts.app', ['title' => __('portal.page_title')])

@section('content')
    <div class="tc-workspace max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <header class="tc-page-heading">
            <p class="tc-section-kicker">{{ __('portal.kicker') }}</p>
            <h1 class="text-3xl font-bold text-gray-900">{{ __('portal.title') }}</h1>
            <p class="mt-2 max-w-2xl text-gray-600">{{ __('portal.intro') }}</p>
            @guest
                <a href="{{ route('empresa.registro') }}" class="tc-btn-outline mt-4 inline-flex">{{ __('company_registration.link_from_portal') }}</a>
            @endguest
        </header>

        @if($empresas->isEmpty())
            <p class="tc-card p-8 text-center text-gray-500">{{ __('portal.empty') }}</p>
        @else
            <ul class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3" role="list">
                @foreach($empresas as $empresa)
                    <li>
                        <a href="{{ route('portal.inicio', ['empresa' => $empresa->slug]) }}"
                           class="tc-card group flex h-full flex-col gap-4 border border-gray-100 p-6 transition hover:-translate-y-0.5 hover:shadow-md"
                           style="--tc-empresa-color: {{ $empresa->colorPrimario ?? \App\Services\EmpresaPortal::COLOR_PREDETERMINADO }}">
                            <span class="flex items-center gap-4">
                                @if($empresa->tieneLogo())
                                    <img src="{{ $empresa->logoUrl() }}" alt="" class="h-14 w-14 rounded-xl bg-white object-contain p-1 ring-1 ring-gray-100" loading="lazy">
                                @else
                                    <span class="flex h-14 w-14 items-center justify-center rounded-xl text-xl font-bold text-white" style="background: var(--tc-empresa-color)" aria-hidden="true">{{ mb_substr($empresa->nombre, 0, 1) }}</span>
                                @endif
                                <strong class="text-lg text-gray-900">{{ $empresa->nombre }}</strong>
                            </span>
                            @if($empresa->descripcion)
                                <span class="line-clamp-3 text-sm text-gray-600">{{ $empresa->descripcion }}</span>
                            @endif
                            <span class="mt-auto text-sm font-semibold" style="color: var(--tc-empresa-color)">{{ __('portal.visit') }} <span aria-hidden="true">→</span></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
