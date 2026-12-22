@extends('layouts.app', ['title' => 'Generar itinerario personalizado'])

@section('content')
<main class="tc-workspace mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
    <a href="{{ route('itinerarios.index') }}" class="text-sm font-semibold text-primary-700 hover:underline">Volver a mis itinerarios</a>
    <h1 class="mt-4 text-3xl font-bold tracking-tight text-slate-900">Generar itinerario personalizado</h1>
    <p @class(['mt-2 text-sm', 'text-amber-700' => $cuotaIA['restantes'] === 0, 'text-slate-600' => $cuotaIA['restantes'] > 0])>
        {{ trans_choice('tourist_plan.remaining', $cuotaIA['restantes'], ['count' => $cuotaIA['restantes']]) }}
        {{ __('tourist_plan.renews', ['date' => $cuotaIA['renueva_el']->locale(app()->getLocale())->isoFormat(__('tourist_plan.renewal_format'))]) }}
    </p>

    @if($seleccion === null && $errors->any())
        <ul role="alert" class="mt-5 list-inside list-disc rounded-xl bg-red-50 p-4 text-sm text-red-800">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('itinerarios.personalizado.generar') }}" class="tc-card mt-6 space-y-5 p-5 sm:p-7" data-envio-unico>
        @csrf
        <div>
            <label for="indicaciones" class="block text-lg font-bold text-slate-900">Indicaciones para tu viaje</label>
            <p id="indicaciones-ayuda" class="mb-2 mt-1 text-sm text-slate-600">Usaremos tu presupuesto y horario guardados. Si quieres cambiarlos para este viaje, indícalo aquí.</p>
            <textarea id="indicaciones" name="indicaciones" rows="3" maxlength="2000" class="tc-input" aria-describedby="indicaciones-ayuda" placeholder="Por ejemplo, quiero visitar un museo por la tarde y gastar hasta S/ 100.">{{ old('indicaciones') }}</textarea>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <label class="space-y-1 text-sm font-semibold">Destino
                <select name="destino_id" class="tc-select">
                    <option value="">Selecciona un destino</option>
                    @foreach($destinos as $destino)
                        <option value="{{ $destino->id }}" @selected((string) old('destino_id') === (string) $destino->id)>{{ $destino->nombre }}</option>
                    @endforeach
                </select>
            </label>
            <label class="space-y-1 text-sm font-semibold">Fecha de inicio
                <input name="fecha_inicio" type="date" class="tc-input" value="{{ old('fecha_inicio') }}">
            </label>
            <label class="space-y-1 text-sm font-semibold">Fecha de finalización
                <input name="fecha_fin" type="date" class="tc-input" value="{{ old('fecha_fin') }}">
            </label>
        </div>
        @if($categorias->isNotEmpty())
            <fieldset>
                <legend class="mb-2 text-sm font-semibold">Categorías de interés</legend>
                <p class="mb-2 text-sm text-slate-600">Si no marcas ninguna, se usarán tus preferencias guardadas.</p>
                <div class="flex flex-wrap gap-3">
                    @foreach($categorias as $categoria)
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            <input type="checkbox" name="categorias_interes[]" value="{{ $categoria->id }}" @checked(in_array((string) $categoria->id, array_map('strval', old('categorias_interes', []) ?: []), true))>
                            {{ $categoria->nombre }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endif
        <button class="tc-btn-primary disabled:opacity-50" type="submit" data-texto-enviando="Generando itinerario…" @disabled($destinos->isEmpty())>Generar propuesta</button>
        {{-- Se muestra al enviar (resources/js/app.js): la generación con IA puede tardar hasta un minuto. --}}
        <div data-estado-envio hidden role="status" aria-live="polite" class="flex items-center gap-3 rounded-xl border border-primary-100 bg-primary-50 p-4 text-sm text-primary-900">
            <svg class="h-6 w-6 shrink-0 animate-spin text-primary-700 motion-reduce:animate-none" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25"></circle>
                <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" stroke-linecap="round"></path>
            </svg>
            <div>
                <p class="font-semibold">Generando tu itinerario…</p>
                <p>La IA está armando la propuesta con el catálogo y tus preferencias. Puede tardar hasta un minuto; no cierres ni recargues la página.</p>
            </div>
        </div>
    </form>

    <section class="mt-9" aria-labelledby="titulo-propuestas">
        <h2 id="titulo-propuestas" class="text-xl font-bold text-slate-900">Propuestas generadas</h2>
        @if($propuestas === [])
            <p class="mt-3 text-sm text-slate-600">Aquí aparecerán tus propuestas al generarlas.</p>
        @else
            <p class="mt-2 text-sm text-slate-600">Selecciona una propuesta para revisar su recorrido y consultar los establecimientos opcionales.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($propuestas as $id => $resultado)
                    <article @class(['tc-card flex flex-col gap-3 p-5', 'ring-2 ring-primary-600' => $id === $propuesta])>
                        <h3 class="font-bold text-slate-900">
                            <a class="hover:underline" href="{{ route('itinerarios.personalizado', $id) }}#detalle-propuesta" @if($id === $propuesta) aria-current="true" data-proposal-open @endif>
                                {{ $destinos->get($resultado['destino_id'])?->nombre ?? 'Destino no disponible' }}
                            </a>
                        </h3>
                        <p class="text-sm text-slate-600">{{ $resultado['dias'][0]['fecha'] }} a {{ $resultado['dias'][array_key_last($resultado['dias'])]['fecha'] }}</p>
                        <p class="text-sm text-slate-700">{{ $resultado['costo_total_estimado'] === null ? 'Costo pendiente de estimar' : 'S/ '.$resultado['costo_total_estimado'].' estimados' }}</p>
                        <div class="mt-auto flex flex-wrap gap-2">
                            <a class="tc-btn-outline" href="{{ route('itinerarios.personalizado', $id) }}#detalle-propuesta" @if($id === $propuesta) data-proposal-open data-selected-proposal-details @endif>Ver detalles</a>
                            @if($resultado['estado_propuesta'] !== 'sin_propuesta')
                                <a class="tc-btn-primary" href="{{ route('itinerarios.personalizado', $id) }}#confirmar-propuesta" @if($id === $propuesta) data-proposal-open @endif>Confirmar</a>
                            @endif
                            <form method="POST" action="{{ route('itinerarios.personalizado.descartar', $id) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tc-btn-outline">Descartar</button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    @if($seleccion !== null)
        @include('itinerarios::detalle-propuesta')
    @endif
</main>
@endsection
