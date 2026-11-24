@extends('layouts.app', ['title' => 'Generar itinerario personalizado'])

@section('content')
<main class="tc-workspace mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
    <a href="{{ route('itinerarios.index') }}" class="text-sm font-semibold text-primary-700 hover:underline">Volver a mis itinerarios</a>
    <h1 class="mt-4 text-3xl font-bold tracking-tight text-slate-900">Generar itinerario personalizado</h1>

    @if($errors->any())
        <ul role="alert" class="mt-5 list-inside list-disc rounded-xl bg-red-50 p-4 text-sm text-red-800">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('itinerarios.personalizado.generar') }}" class="tc-card mt-6 space-y-5 p-5 sm:p-7">
        @csrf
        <div>
            <label for="indicaciones" class="block text-lg font-bold text-slate-900">Indicaciones para tu viaje</label>
            <p id="indicaciones-ayuda" class="mb-2 mt-1 text-sm text-slate-600">Describe tu viaje con tus propias palabras. Los campos que completes abajo tendrán prioridad. Si falta un dato necesario, te pediremos que lo aclares.</p>
            <textarea id="indicaciones" name="indicaciones" rows="3" maxlength="2000" class="tc-input" aria-describedby="indicaciones-ayuda" placeholder="Por ejemplo, me gustaría caminar por paisajes naturales y visitar sitios históricos.">{{ old('indicaciones') }}</textarea>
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
            <label class="space-y-1 text-sm font-semibold">Presupuesto máximo (S/)
                <input name="presupuesto_maximo" type="number" min="0" max="99999999.99" step="0.01" class="tc-input" value="{{ old('presupuesto_maximo') }}">
            </label>
            <label class="space-y-1 text-sm font-semibold">Jornada preferida
                <select name="jornada_preferida" class="tc-select">
                    <option value="">Usar mi preferencia</option>
                    @foreach(['manana' => 'Mañana', 'tarde' => 'Tarde', 'completa' => 'Día completo'] as $valor => $nombre)
                        <option value="{{ $valor }}" @selected(old('jornada_preferida') === $valor)>{{ $nombre }}</option>
                    @endforeach
                </select>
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
        <button class="tc-btn-primary disabled:opacity-50" type="submit" @disabled($destinos->isEmpty())>Generar propuesta</button>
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
                            <a class="hover:underline" href="{{ route('itinerarios.personalizado', $id) }}#detalle-propuesta" @if($id === $propuesta) aria-current="true" @endif>
                                {{ $destinos->get($resultado['destino_id'])?->nombre ?? 'Destino no disponible' }}
                            </a>
                        </h3>
                        <p class="text-sm text-slate-600">{{ $resultado['dias'][0]['fecha'] }} a {{ $resultado['dias'][array_key_last($resultado['dias'])]['fecha'] }}</p>
                        <p class="text-sm text-slate-700">{{ $resultado['costo_total_estimado'] === null ? 'Costo pendiente de estimar' : 'S/ '.$resultado['costo_total_estimado'].' estimados' }}</p>
                        <div class="mt-auto flex flex-wrap gap-2">
                            <a class="tc-btn-outline" href="{{ route('itinerarios.personalizado', $id) }}#detalle-propuesta">Ver detalles</a>
                            @if($resultado['estado_propuesta'] !== 'sin_propuesta')
                                <a class="tc-btn-primary" href="{{ route('itinerarios.personalizado', $id) }}#confirmar-propuesta">Confirmar</a>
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
        <section id="detalle-propuesta" class="tc-card mt-8 scroll-mt-6 space-y-5 p-5 sm:p-7" aria-labelledby="titulo-detalle">
            <h2 id="titulo-detalle" class="text-xl font-bold text-slate-900">Atractivos y actividades de la propuesta</h2>
            @if(isset($seleccion['interpretacion']))
                <div class="rounded-xl bg-slate-50 p-4 text-sm text-slate-700">
                    @if(isset($seleccion['interpretacion']['advertencia']))
                        <p role="status">{{ $seleccion['interpretacion']['advertencia'] }}</p>
                    @else
                        <h3 class="font-semibold text-slate-900">Cómo se interpretaron tus indicaciones</h3>
                        <p class="mt-1">{{ $seleccion['interpretacion']['resumen'] }}</p>
                        @if($seleccion['interpretacion']['preferencias'] !== [])
                            <p class="mt-1">Preferencias descritas · {{ implode(', ', $seleccion['interpretacion']['preferencias']) }}</p>
                        @endif
                    @endif
                </div>
            @endif
            @if(isset($seleccion['explicacion_propuesta']['texto']))
                <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-700">{{ $seleccion['explicacion_propuesta']['texto'] }}</p>
            @endif
            @foreach($seleccion['dias'] as $dia)
                <div class="border-t border-slate-100 pt-4">
                    <h3 class="font-semibold text-slate-900">Día {{ $dia['numero_dia'] }} · {{ $dia['fecha'] }}</h3>
                    <ul class="mt-2 space-y-2 text-sm text-slate-700">
                        @forelse($dia['items'] as $item)
                            @php($entidad = ($entidades[$item['entidad_tipo']] ?? collect())->get($item['entidad_id']))
                            @php($tramo = $dia['desplazamientos'][$loop->index - 1] ?? null)
                            @if($tramo !== null && $tramo['tiempo_a_pie_estimado_min'] !== null)
                                <li class="text-xs text-slate-600">
                                    Traslado estimado a pie · {{ $tramo['tiempo_a_pie_estimado_min'] }} min a partir de {{ $tramo['distancia_linea_recta_km'] }} km en línea recta
                                </li>
                            @elseif($tramo !== null)
                                <li class="text-xs text-amber-800">Traslado sin estimación · {{ $tramo['minutos_reservados'] }} min reservados entre visitas</li>
                            @endif
                            <li><span class="font-semibold">{{ $item['hora_inicio'] }}–{{ $item['hora_fin'] }}</span> · {{ $entidad?->nombre ?? ucfirst($item['entidad_tipo']).' #'.$item['entidad_id'] }} · {{ $item['costo_estimado'] === null ? 'Costo pendiente' : 'S/ '.$item['costo_estimado'] }}</li>
                        @empty
                            <li>Sin visitas programadas.</li>
                        @endforelse
                    </ul>
                </div>
            @endforeach
            @if($seleccion['advertencias'] !== [])
                <ul class="list-inside list-disc rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                    @foreach($seleccion['advertencias'] as $aviso)
                        <li>{{ isset($aviso['fecha']) ? $aviso['fecha'].' · ' : '' }}{{ $aviso['mensaje'] }}
                            @if(isset($aviso['motivos']))
                                {{ implode(', ', array_map(fn ($motivo) => match ($motivo) {
                                    'CERRADO_ESE_DIA' => 'lugares cerrados',
                                    'FUERA_DE_JORNADA' => 'fuera de la jornada elegida',
                                    'HORARIO_INCOMPATIBLE' => 'horarios incompatibles',
                                    'PRESUPUESTO_INSUFICIENTE' => 'presupuesto insuficiente',
                                    'COSTO_NO_DISPONIBLE' => 'costos sin publicar',
                                    default => 'sin candidatos disponibles',
                                }, $aviso['motivos'])) }}.
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="border-t border-slate-100 pt-5">
                <h3 class="text-lg font-bold text-slate-900">Establecimientos opcionales</h3>
                <p class="mt-1 text-sm text-slate-600">{{ $complementos['mensaje'] ?? 'Los establecimientos complementarios quedan fuera del presupuesto de la propuesta.' }}</p>
                @if($complementos === null)
                    <p class="mt-2 text-sm text-amber-800" role="status">No se pudieron consultar los establecimientos en este momento.</p>
                @else
                    <ul class="mt-3 grid gap-3 sm:grid-cols-2">
                        @forelse($complementos['establecimientos'] as $lugar)
                            <li class="rounded-xl border border-slate-200 p-3 text-sm">
                                <p class="font-semibold text-slate-900">{{ $lugar['nombre'] }}</p>
                                @if(!empty($lugar['direccion']))<p class="text-slate-600">{{ $lugar['direccion'] }}</p>@endif
                                @if(!empty($lugar['rango_precio']))<p class="text-slate-600">Rango de precio {{ $lugar['rango_precio'] }}</p>@endif
                            </li>
                        @empty
                            <li class="text-sm text-slate-600">No hay establecimientos disponibles para este destino.</li>
                        @endforelse
                    </ul>
                @endif
            </div>

            @if($seleccion['estado_propuesta'] !== 'sin_propuesta')
                <form id="confirmar-propuesta" method="POST" action="{{ route('itinerarios.personalizado.confirmar', $propuesta) }}" class="scroll-mt-6 space-y-3 border-t border-slate-100 pt-5">
                    @csrf
                    <label class="block max-w-md space-y-1 text-sm font-semibold">Nombre del itinerario
                        <input name="nombre" class="tc-input" required maxlength="150" value="{{ old('nombre', $destinos->get($seleccion['destino_id'])?->nombre) }}">
                    </label>
                    @php($indiceCosto = 0)
                    @foreach($seleccion['dias'] as $dia)
                        @foreach($dia['items'] as $item)
                            @if($item['costo_estimado'] === null)
                                <input type="hidden" name="costos_estimados[{{ $indiceCosto }}][numero_dia]" value="{{ $dia['numero_dia'] }}">
                                <input type="hidden" name="costos_estimados[{{ $indiceCosto }}][numero_visita]" value="{{ $loop->iteration }}">
                                <label class="block max-w-md space-y-1 text-sm font-semibold">Costo estimado (S/) · día {{ $dia['numero_dia'] }}, visita {{ $loop->iteration }}
                                    <input type="number" name="costos_estimados[{{ $indiceCosto }}][costo_estimado]" required min="0" max="99999999.99" step="0.01" class="tc-input" value="{{ old('costos_estimados.'.$indiceCosto.'.costo_estimado') }}">
                                </label>
                                @php($indiceCosto++)
                            @endif
                        @endforeach
                    @endforeach
                    <button class="tc-btn-primary" type="submit">Confirmar y guardar itinerario</button>
                </form>
            @endif
        </section>
    @endif
</main>
@endsection
