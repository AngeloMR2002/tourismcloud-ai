@extends('layouts.app', ['title' => __('trips.calendar')])

@section('content')
@php
    $colores = ['pendiente' => 'bg-amber-100 text-amber-900 border-amber-300', 'atendido' => 'bg-emerald-100 text-emerald-900 border-emerald-300', 'cancelado' => 'bg-slate-100 text-slate-500 border-slate-300 line-through'];
    $enlace = fn (array $cambios = []) => route($prefijo.'.calendario.index', array_filter(array_replace(['vista' => $vista, 'fecha' => $ancla->toDateString(), 'estado' => $filtros['estado'] ?? null, 'destino_id' => $filtros['destino_id'] ?? null], $cambios), fn ($valor) => $valor !== null && $valor !== ''));
    $nombreTurista = fn ($viaje) => $viaje->turista ? trim($viaje->turista->nombre.' '.$viaje->turista->apellido) : __('trips.tourist_unavailable');
    $diasSemana = collect(range(0, 6))->map(fn ($dia) => \Carbon\CarbonImmutable::now()->startOfWeek(\Carbon\CarbonImmutable::MONDAY)->addDays($dia)->locale(app()->getLocale())->isoFormat('ddd'));
@endphp
<main class="tc-workspace mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <header class="tc-page-heading flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-semibold text-primary-700">{{ $esAdministrador ? __('trips.all_company') : __('trips.my_destinations') }}</p>
            <h1 class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ __('trips.calendar') }}</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('trips.calendar_intro') }}</p>
        </div>
    </header>

    <section class="mt-6 grid gap-4 sm:grid-cols-2" aria-label="{{ __('trips.upcoming') }}">
        <article class="tc-card p-5">
            <p class="text-sm text-slate-500">{{ __('trips.upcoming') }}</p>
            <p class="mt-2 text-3xl font-bold tracking-tight text-slate-900">{{ $proximos['viajes']->count() }}</p>
            <ul class="mt-3 space-y-1 text-sm">
                @forelse($proximos['viajes']->take(5) as $viaje)
                    <li><a href="{{ route($prefijo.'.calendario.show', $viaje) }}" class="font-medium text-primary-700 hover:underline">{{ $viaje->envio->fecha_inicio->format('d/m') }} · {{ $nombreTurista($viaje) }}</a> <span class="text-slate-500">— {{ $viaje->destino?->nombre ?? __('modules.destination_unavailable') }}</span></li>
                @empty
                    <li class="text-slate-500">{{ __('trips.no_upcoming') }}</li>
                @endforelse
            </ul>
        </article>
        <article class="tc-card p-5">
            <p class="text-sm text-slate-500">{{ __('trips.pending_attention') }}</p>
            <p class="mt-2 text-3xl font-bold tracking-tight {{ $proximos['pendientes'] > 0 ? 'text-amber-700' : 'text-slate-900' }}">{{ $proximos['pendientes'] }}</p>
            <p class="mt-2 text-xs text-slate-500">{{ __('trips.pending_hint') }}</p>
        </article>
    </section>

    @if($errors->any())
        <div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"><ul class="list-inside list-disc space-y-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section class="tc-card mt-6 p-4 sm:p-5" aria-label="{{ __('trips.navigation') }}">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $enlace(['fecha' => $anterior->toDateString()]) }}" class="tc-btn-outline px-3" aria-label="{{ __('trips.previous') }}">←</a>
                <a href="{{ $enlace(['fecha' => $hoy->toDateString()]) }}" class="tc-btn-outline">{{ __('trips.today') }}</a>
                <a href="{{ $enlace(['fecha' => $siguiente->toDateString()]) }}" class="tc-btn-outline px-3" aria-label="{{ __('trips.next') }}">→</a>
                <h2 class="ml-2 text-lg font-bold capitalize text-slate-900">
                    @if($vista === 'mes')
                        {{ $ancla->locale(app()->getLocale())->isoFormat('MMMM YYYY') }}
                    @else
                        {{ __('trips.week_of', ['start' => $dias[0]['fecha']->format('d/m'), 'end' => $dias[6]['fecha']->format('d/m/Y')]) }}
                    @endif
                </h2>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <nav class="inline-flex rounded-xl border border-slate-200 p-1" aria-label="{{ __('trips.view') }}">
                    <a href="{{ $enlace(['vista' => 'mes']) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold {{ $vista === 'mes' ? 'bg-primary-600 text-white' : 'text-slate-600' }}" @if($vista === 'mes') aria-current="page" @endif>{{ __('trips.month') }}</a>
                    <a href="{{ $enlace(['vista' => 'semana']) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold {{ $vista === 'semana' ? 'bg-primary-600 text-white' : 'text-slate-600' }}" @if($vista === 'semana') aria-current="page" @endif>{{ __('trips.week') }}</a>
                </nav>
                <form method="GET" action="{{ route($prefijo.'.calendario.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="vista" value="{{ $vista }}">
                    <input type="hidden" name="fecha" value="{{ $ancla->toDateString() }}">
                    @if($esAdministrador)
                        <label class="sr-only" for="filtro-destino">{{ __('modules.destination') }}</label>
                        <select id="filtro-destino" name="destino_id" class="tc-select w-auto">
                            <option value="">{{ __('trips.all_destinations') }}</option>
                            @foreach($destinos as $destino)<option value="{{ $destino->id }}" @selected((string) ($filtros['destino_id'] ?? '') === (string) $destino->id)>{{ $destino->nombre }}</option>@endforeach
                        </select>
                    @endif
                    <label class="sr-only" for="filtro-estado">{{ __('trips.status') }}</label>
                    <select id="filtro-estado" name="estado" class="tc-select w-auto">
                        <option value="">{{ __('trips.all_statuses') }}</option>
                        @foreach(\App\Modules\Itinerarios\Http\Controllers\CalendarioViajesController::ESTADOS as $opcion)<option value="{{ $opcion }}" @selected(($filtros['estado'] ?? null) === $opcion)>{{ __('trips.state.'.$opcion) }}</option>@endforeach
                    </select>
                    <button type="submit" class="tc-btn-primary">{{ __('trips.filter') }}</button>
                </form>
            </div>
        </div>
        <ul class="mt-4 flex flex-wrap gap-3 text-xs" aria-label="{{ __('trips.legend') }}">
            @foreach($colores as $situacion => $clases)<li class="inline-flex items-center gap-1.5"><span class="inline-block h-3 w-3 rounded border {{ $clases }}" aria-hidden="true"></span>{{ __('trips.state.'.$situacion) }}</li>@endforeach
        </ul>
        @if($limiteAlcanzado)
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">{{ __('trips.limit_reached') }}</p>
        @endif
    </section>

    @if($vista === 'mes')
        {{-- Pantallas medianas y grandes: cuadrícula de lunes a domingo con una barra por viaje. --}}
        <section class="tc-card mt-6 hidden overflow-hidden md:block" aria-label="{{ __('trips.month') }}">
            <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center text-xs font-semibold uppercase text-slate-500">
                @foreach($diasSemana as $nombreDia)<div class="py-2">{{ $nombreDia }}</div>@endforeach
            </div>
            @foreach($semanas as $semana)
                <div class="border-b border-slate-100 last:border-b-0">
                    <div class="grid grid-cols-7">
                        @foreach($semana['dias'] as $dia)
                            <div class="border-r border-slate-100 px-2 pt-1.5 text-right text-xs last:border-r-0 {{ $dia->month !== $ancla->month ? 'text-slate-300' : 'text-slate-600' }}">
                                <span class="{{ $dia->isSameDay($hoy) ? 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-primary-600 font-bold text-white' : '' }}">{{ $dia->day }}</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="grid min-h-16 grid-cols-7 gap-y-1 px-1 pb-2 pt-1" style="grid-auto-flow: dense;">
                        @foreach($semana['barras'] as $barra)
                            @php($situacion = \App\Modules\Itinerarios\Http\Controllers\CalendarioViajesController::situacion($barra['viaje']))
                            <a href="{{ route($prefijo.'.calendario.show', $barra['viaje']) }}" style="grid-column: {{ $barra['columna'] }} / span {{ $barra['dias'] }};"
                               class="mx-0.5 truncate border px-2 py-1 text-xs font-medium hover:opacity-80 {{ $colores[$situacion] }} {{ $barra['sigueAntes'] ? 'rounded-l-none' : 'rounded-l-md' }} {{ $barra['sigueDespues'] ? 'rounded-r-none' : 'rounded-r-md' }}"
                               title="{{ $nombreTurista($barra['viaje']) }} · {{ $barra['viaje']->destino?->nombre }} · {{ __('trips.state.'.$situacion) }}">
                                {{ $nombreTurista($barra['viaje']) }} · {{ $barra['viaje']->destino?->nombre ?? __('modules.destination_unavailable') }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>

        {{-- Móvil: lista ordenada por fecha de inicio. --}}
        <section class="mt-6 space-y-3 md:hidden" aria-label="{{ __('trips.list') }}">
            @forelse($viajes as $viaje)
                @php($situacion = \App\Modules\Itinerarios\Http\Controllers\CalendarioViajesController::situacion($viaje))
                <a href="{{ route($prefijo.'.calendario.show', $viaje) }}" class="tc-card block border-l-4 p-4 {{ $colores[$situacion] }}">
                    <p class="text-sm font-semibold">{{ $viaje->envio->fecha_inicio->format('d/m') }} – {{ $viaje->envio->fecha_fin->format('d/m/Y') }}</p>
                    <p class="mt-1 text-sm">{{ $nombreTurista($viaje) }} · {{ $viaje->destino?->nombre ?? __('modules.destination_unavailable') }}</p>
                    <p class="mt-1 text-xs">{{ __('trips.state.'.$situacion) }}</p>
                </a>
            @empty
                <p class="tc-card p-5 text-center text-sm text-slate-500">{{ __('trips.no_trips') }}</p>
            @endforelse
        </section>
        @if($viajes->isEmpty())
            <p class="mt-4 hidden text-center text-sm text-slate-500 md:block">{{ __('trips.no_trips') }}</p>
        @endif
    @else
        <section class="mt-6 space-y-4" aria-label="{{ __('trips.week') }}">
            @foreach($dias as $dia)
                <article class="tc-card overflow-hidden">
                    <h3 class="border-b border-slate-100 px-5 py-3 text-sm font-bold capitalize {{ $dia['fecha']->isSameDay($hoy) ? 'bg-primary-50 text-primary-800' : 'text-slate-900' }}">{{ $dia['fecha']->locale(app()->getLocale())->isoFormat('dddd D [/] MM') }}</h3>
                    @if($dia['viajes'] === [])
                        <p class="px-5 py-3 text-sm text-slate-400">{{ __('trips.no_trips_day') }}</p>
                    @else
                        <ul class="divide-y divide-slate-100">
                            @foreach($dia['viajes'] as $fila)
                                @php($situacion = \App\Modules\Itinerarios\Http\Controllers\CalendarioViajesController::situacion($fila['viaje']))
                                <li class="px-5 py-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <a href="{{ route($prefijo.'.calendario.show', $fila['viaje']) }}" class="font-semibold text-primary-700 hover:underline">{{ $nombreTurista($fila['viaje']) }} · {{ $fila['viaje']->destino?->nombre ?? __('modules.destination_unavailable') }}</a>
                                        <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $colores[$situacion] }}">{{ __('trips.state.'.$situacion) }}</span>
                                    </div>
                                    @if($fila['items']->isEmpty())
                                        <p class="mt-1 text-sm text-slate-500">{{ __('trips.no_visits_day') }}</p>
                                    @else
                                        <ul class="mt-2 space-y-1 text-sm text-slate-700">
                                            @foreach($fila['items'] as $item)
                                                <li><span class="font-mono text-xs text-slate-500">{{ substr($item->hora_inicio, 0, 5) }}–{{ substr($item->hora_fin, 0, 5) }}</span> {{ $visitas[$item->entidad_tipo]->get($item->entidad_id)?->nombre ?? __('modules.itinerary_item_unavailable') }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach
        </section>
    @endif
</main>
@endsection
