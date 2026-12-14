{{-- Marca del encabezado: la empresa del portal (o la del personal); sin empresa, la de la plataforma. --}}
@isset($marcaEmpresa)
    <a href="{{ route('portal.inicio', ['empresa' => $marcaEmpresa->slug]) }}" class="tc-brand">
        <div class="tc-brand__mark">
            @if($marcaEmpresa->tieneLogo())
                <img src="{{ $marcaEmpresa->logoUrl() }}" alt="{{ __('portal.logo_alt', ['company' => $marcaEmpresa->nombre]) }}" class="w-full h-full object-contain">
            @else
                <span class="flex h-full w-full items-center justify-center rounded-lg font-bold text-white" style="background: var(--color-primary-500)" aria-hidden="true">{{ mb_substr($marcaEmpresa->nombre, 0, 1) }}</span>
            @endif
        </div>
        <span>{{ $marcaEmpresa->nombre }}</span>
    </a>
    @if(! auth()->check() || auth()->user()->isTurista())
        <a href="{{ route('inicio') }}" class="hidden text-xs font-medium text-neutral-500 underline-offset-2 hover:text-neutral-800 hover:underline sm:inline">{{ __('portal.change_company') }}</a>
    @endif
@else
    <a href="{{ route('inicio') }}" class="tc-brand">
        <div class="tc-brand__mark">
            <img src="{{ asset('images/logo_tourism.png') }}" alt="TourismCloud AI" class="w-full h-full object-contain">
        </div>
        <span>TourismCloud <b>AI</b></span>
    </a>
@endisset
