@extends('layouts.app', ['title' => $viaje->nombre])

@section('content')
@php
    $situacion = \App\Modules\Itinerarios\Http\Controllers\CalendarioViajesController::situacion($viaje);
    $colores = ['pendiente' => 'bg-amber-100 text-amber-900', 'atendido' => 'bg-emerald-100 text-emerald-900', 'cancelado' => 'bg-slate-100 text-slate-600'];
    $envio = $viaje->envio;
@endphp
<main class="tc-workspace mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
    <a href="{{ route($prefijo.'.calendario.index', ['fecha' => $envio->fecha_inicio->toDateString()]) }}" class="inline-flex items-center gap-2 text-sm font-semibold text-primary-700 hover:underline"><span aria-hidden="true">←</span> {{ __('trips.calendar') }}</a>
    <header class="tc-page-heading mt-5">
        <p class="text-sm font-semibold text-primary-700">{{ $viaje->destino?->nombre ?? __('modules.destination_unavailable') }}</p>
        <h1 class="mt-1 break-words text-3xl font-bold tracking-tight text-slate-900">{{ $viaje->nombre }}</h1>
        <span class="mt-3 inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $colores[$situacion] }}">{{ __('trips.state.'.$situacion) }}</span>
    </header>

    @if($errors->any())
        <div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert"><ul class="list-inside list-disc space-y-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="mt-7 grid gap-5 lg:grid-cols-3">
        <section class="tc-card p-5 sm:p-6" aria-labelledby="contacto-heading">
            <h2 id="contacto-heading" class="text-lg font-bold text-slate-900">{{ __('trips.contact') }}</h2>
            @if($viaje->turista)
                <p class="mt-3 font-semibold text-slate-900">{{ trim($viaje->turista->nombre.' '.$viaje->turista->apellido) }}</p>
                <p class="mt-1 text-sm"><a href="mailto:{{ $viaje->turista->email }}" class="text-primary-700 hover:underline">{{ $viaje->turista->email }}</a></p>
            @else
                <p class="mt-3 text-sm text-slate-500">{{ __('trips.tourist_unavailable') }}</p>
            @endif
            @if($envio->contacto_telefono)
                <p class="mt-1 text-sm text-slate-700">{{ $envio->contacto_telefono }}</p>
                @if($whatsapp)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="tc-btn-outline mt-3 inline-flex">{{ __('trips.whatsapp') }}</a>
                @endif
            @endif
        </section>

        <dl class="tc-card grid grid-cols-2 gap-4 p-5 sm:p-6 lg:col-span-2">
            <div><dt class="text-sm text-slate-500">{{ __('trips.dates') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $envio->fecha_inicio->format('d/m/Y') }} – {{ $envio->fecha_fin->format('d/m/Y') }}</dd></div>
            <div><dt class="text-sm text-slate-500">{{ __('modules.duration') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $viaje->dias }} {{ $viaje->dias === 1 ? __('modules.day') : __('modules.days') }}</dd></div>
            <div><dt class="text-sm text-slate-500">{{ __('modules.reference_budget') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $viaje->presupuesto_total ? 'S/ '.number_format((float) $viaje->presupuesto_total, 2) : __('modules.to_define') }}</dd></div>
            <div><dt class="text-sm text-slate-500">{{ __('trips.sent_at') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $envio->enviado_at->timezone(\App\Modules\Itinerarios\Services\ViajesEmpresa::ZONA_HORARIA)->format('d/m/Y H:i') }}</dd></div>
            @if($envio->atendido_at)
                <div class="col-span-2"><dt class="text-sm text-slate-500">{{ __('trips.attended_at') }}</dt><dd class="mt-1 font-semibold text-emerald-800">{{ $envio->atendido_at->timezone(\App\Modules\Itinerarios\Services\ViajesEmpresa::ZONA_HORARIA)->format('d/m/Y H:i') }}</dd></div>
            @endif
            @if($envio->motivo_cancelacion)
                <div class="col-span-2"><dt class="text-sm text-slate-500">{{ __('trips.cancel_reason') }}</dt><dd class="mt-1 whitespace-pre-line text-sm text-slate-800">{{ $envio->motivo_cancelacion }}</dd></div>
            @endif
        </dl>
    </div>

    @if($viaje->descripcion)
        <section class="mt-6"><h2 class="text-sm font-semibold text-slate-900">{{ __('modules.trip_notes') }}</h2><p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600">{{ $viaje->descripcion }}</p></section>
    @endif

    <section class="tc-card mt-6 overflow-hidden" aria-labelledby="dias-heading">
        <h2 id="dias-heading" class="border-b border-slate-100 px-5 py-4 text-lg font-bold text-slate-900 sm:px-6">{{ __('modules.day_by_day') }}</h2>
        <ol class="divide-y divide-slate-100">
            @foreach($viaje->diasItinerario ?? [] as $dia)
                <li class="px-5 py-4 sm:px-6">
                    <h3 class="font-semibold text-slate-900">{{ __('modules.day_number', ['number' => $dia->numero_dia]) }} <span class="font-normal text-slate-500">· {{ $dia->fecha?->format('d/m/Y') }}</span></h3>
                    @if($dia->items->isEmpty())
                        <p class="mt-1 text-sm text-slate-500">{{ __('trips.no_visits_day') }}</p>
                    @else
                        <ul class="mt-2 space-y-1 text-sm text-slate-700">
                            @foreach($dia->items as $item)
                                <li><span class="font-mono text-xs text-slate-500">{{ substr($item->hora_inicio, 0, 5) }}–{{ substr($item->hora_fin, 0, 5) }}</span> {{ $visitas[$item->entidad_tipo]->get($item->entidad_id)?->nombre ?? __('modules.itinerary_item_unavailable') }}</li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    @if($viaje->estado === 'confirmado')
        <section class="mt-6 grid gap-5 lg:grid-cols-2" aria-label="{{ __('trips.actions') }}">
            <div class="tc-card p-5 sm:p-6">
                <h2 class="font-bold text-slate-900">{{ __('trips.attend') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('trips.attend_hint') }}</p>
                @if($envio->atendido_at === null)
                    <form method="POST" action="{{ route($prefijo.'.calendario.atender', $viaje) }}" class="mt-4">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="tc-btn-primary">{{ __('trips.attend') }}</button>
                    </form>
                @else
                    <p class="mt-4 text-sm font-semibold text-emerald-800">{{ __('trips.state.atendido') }}</p>
                @endif
            </div>
            <div class="tc-card p-5 sm:p-6">
                <h2 class="font-bold text-slate-900">{{ __('trips.cancel') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('trips.cancel_card_hint') }}</p>
                <button type="button" class="mt-4 rounded-lg border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-700 transition hover:bg-red-50" onclick="document.getElementById('dialogo-cancelar').showModal()">{{ __('trips.cancel') }}</button>
            </div>
        </section>
        <dialog id="dialogo-cancelar" class="tc-dialog" aria-labelledby="dialogo-cancelar-titulo">
            <form method="POST" action="{{ route($prefijo.'.calendario.cancelar', $viaje) }}" class="p-6">
                @csrf
                @method('PATCH')
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700" aria-hidden="true">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="dialogo-cancelar-titulo" class="text-lg font-bold text-slate-900">{{ __('trips.cancel_title') }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ __('trips.cancel_confirm', ['tourist' => $viaje->turista ? trim($viaje->turista->nombre.' '.$viaje->turista->apellido) : __('trips.tourist_unavailable'), 'start' => $envio->fecha_inicio->format('d/m/Y')]) }}</p>
                    </div>
                </div>
                <label for="motivo" class="mt-5 block text-sm font-semibold text-slate-700">{{ __('trips.cancel_reason') }}</label>
                <textarea id="motivo" name="motivo" rows="4" minlength="10" maxlength="500" required class="tc-input mt-1.5" aria-describedby="motivo-ayuda">{{ old('motivo') }}</textarea>
                <p id="motivo-ayuda" class="mt-1 text-xs text-slate-500">{{ __('trips.cancel_hint') }}</p>
                @error('motivo')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" class="tc-btn-outline justify-center" onclick="this.closest('dialog').close()">{{ __('trips.keep_trip') }}</button>
                    <button type="submit" class="justify-center rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800">{{ __('trips.cancel_submit') }}</button>
                </div>
            </form>
        </dialog>
        @error('motivo')
            <script>document.getElementById('dialogo-cancelar').showModal();</script>
        @enderror
    @endif
</main>
@endsection
