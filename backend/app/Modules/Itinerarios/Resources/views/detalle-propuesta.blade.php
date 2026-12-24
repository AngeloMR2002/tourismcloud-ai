<dialog id="detalle-propuesta" class="tc-proposal-dialog text-slate-900" aria-labelledby="titulo-detalle" data-proposal-dialog>
    <div class="shrink-0 border-b border-slate-200 px-4 pt-4 pb-3 sm:px-7 sm:pt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 id="titulo-detalle" class="text-lg font-bold sm:text-2xl">Detalle del itinerario · {{ $destinos->get($seleccion['destino_id'])?->nombre ?? 'Destino no disponible' }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    {{ $seleccion['dias'][0]['fecha'] }} a {{ $seleccion['dias'][array_key_last($seleccion['dias'])]['fecha'] }}
                    · {{ $seleccion['costo_total_estimado'] === null ? 'Costo pendiente de estimar' : 'S/ '.$seleccion['costo_total_estimado'].' estimados' }}
                </p>
            </div>
            <form method="dialog">
                <button type="submit" class="tc-btn-outline" autofocus>Cerrar</button>
            </form>
        </div>
        <div role="tablist" aria-label="Detalle de la propuesta" class="mt-4 grid grid-cols-2 gap-1 rounded-xl bg-primary-50 p-1">
            <button id="pestana-itinerario" type="button" role="tab" aria-selected="true" aria-controls="panel-itinerario"
                class="rounded-lg px-2 py-2 text-sm font-semibold text-slate-600 aria-selected:bg-white aria-selected:text-primary-700 aria-selected:shadow-sm">
                Itinerario
            </button>
            <button id="pestana-establecimientos" type="button" role="tab" aria-selected="false" aria-controls="panel-establecimientos" tabindex="-1"
                class="rounded-lg px-2 py-2 text-sm font-semibold text-slate-600 aria-selected:bg-white aria-selected:text-primary-700 aria-selected:shadow-sm">
                Establecimientos
            </button>
        </div>
    </div>

    <div class="min-h-0 overflow-y-auto overscroll-contain p-4 sm:px-7 sm:py-6" data-proposal-body>
        <section id="panel-itinerario" role="tabpanel" aria-labelledby="pestana-itinerario" tabindex="0" class="space-y-4">
            @if($errors->any())
                <ul role="alert" class="list-inside list-disc rounded-xl bg-red-50 p-4 text-sm text-red-800">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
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
                <div class="rounded-2xl border border-slate-200 p-4 sm:p-5">
                    <h3 class="font-semibold text-slate-900">Día {{ $dia['numero_dia'] }} · {{ $dia['fecha'] }}</h3>
                    <ul class="mt-3 space-y-2 text-sm text-slate-700">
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
                            <li class="grid gap-1.5 rounded-xl bg-slate-50 px-3 py-2.5 sm:grid-cols-[7rem_1fr_auto] sm:items-center">
                                <span class="font-semibold tabular-nums text-primary-700">{{ $item['hora_inicio'] }}–{{ $item['hora_fin'] }}</span>
                                <span>
                                    <span class="block font-medium text-slate-900">{{ $entidad?->nombre ?? ucfirst($item['entidad_tipo']).' #'.$item['entidad_id'] }}</span>
                                    <span class="text-xs text-slate-600">{{ $item['entidad_tipo'] === 'atractivo' ? 'Atractivo turístico' : 'Actividad turística' }}</span>
                                </span>
                                <span class="text-xs text-slate-600">{{ $item['costo_estimado'] === null ? 'Costo pendiente' : 'S/ '.$item['costo_estimado'] }}</span>
                            </li>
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

            @if($seleccion['estado_propuesta'] !== 'sin_propuesta')
                <form id="confirmar-propuesta" method="POST" action="{{ route('itinerarios.personalizado.confirmar', $propuesta) }}" class="scroll-mt-6 space-y-3 border-t border-slate-100 pt-5" data-envio-unico>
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
                    <button class="tc-btn-primary" type="submit" data-texto-enviando="Guardando itinerario…">Confirmar y guardar itinerario</button>
                </form>
            @endif
        </section>

        <section id="panel-establecimientos" role="tabpanel" aria-labelledby="pestana-establecimientos" tabindex="0" hidden>
            <h3 class="text-lg font-bold">Explora establecimientos del destino</h3>
            <p class="mt-1 text-sm text-slate-600">{{ $complementos['mensaje'] ?? 'Los establecimientos complementarios quedan fuera del presupuesto de la propuesta.' }}</p>
            @if($complementos === null)
                <p class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900" role="status">No se pudieron consultar los establecimientos en este momento.</p>
            @elseif($complementos['establecimientos'] === [])
                <p class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">No hay establecimientos disponibles para este destino.</p>
            @else
                @php($tipos = ['hotel' => 'Hoteles', 'restaurante' => 'Restaurantes', 'cafeteria' => 'Cafeterías', 'transporte' => 'Transporte', 'agencia' => 'Agencias'])
                @foreach(collect($complementos['establecimientos'])->groupBy(fn ($lugar) => $lugar['tipo'] ?? 'otro') as $tipo => $lugares)
                    <div class="mt-5">
                        <h4 class="font-semibold">{{ $tipos[$tipo] ?? 'Otros establecimientos' }}</h4>
                        <ul class="mt-2 grid gap-3 sm:grid-cols-2">
                            @foreach($lugares as $lugar)
                                <li class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                                    @if(isset($lugar['id']))
                                        <a class="font-semibold text-primary-700 hover:underline" href="{{ route('catalogo.establecimientos.show', $lugar['id']) }}">{{ $lugar['nombre'] }}</a>
                                    @else
                                        <p class="font-semibold">{{ $lugar['nombre'] }}</p>
                                    @endif
                                    @if(!empty($lugar['direccion']))<p class="mt-1 text-slate-600">{{ $lugar['direccion'] }}</p>@endif
                                    @if(!empty($lugar['rango_precio']))<p class="mt-1 text-slate-600">Rango de precio · {{ $lugar['rango_precio'] }}</p>@endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            @endif
        </section>
    </div>
</dialog>

@push('scripts')
    <script>
        (() => {
            const dialog = document.querySelector('[data-proposal-dialog]');
            const tabs = [...dialog.querySelectorAll('[role="tab"]')];
            const body = dialog.querySelector('[data-proposal-body]');
            const panels = tabs.map(tab => document.getElementById(tab.getAttribute('aria-controls')));

            function select(index) {
                tabs.forEach((tab, position) => {
                    const active = position === index;
                    tab.setAttribute('aria-selected', String(active));
                    tab.tabIndex = active ? 0 : -1;
                    panels[position].hidden = !active;
                });
                body.scrollTop = 0;
            }

            tabs.forEach((tab, index) => {
                tab.addEventListener('click', () => select(index));
                tab.addEventListener('keydown', event => {
                    const targets = { ArrowLeft: (index + tabs.length - 1) % tabs.length, ArrowRight: (index + 1) % tabs.length, Home: 0, End: tabs.length - 1 };
                    if (!Object.hasOwn(targets, event.key)) return;
                    event.preventDefault();
                    select(targets[event.key]);
                    tabs[targets[event.key]].focus();
                });
            });

            const details = document.querySelector('[data-selected-proposal-details]');
            let trigger = details;

            function open(hash) {
                select(0);
                dialog.showModal();

                if (hash === '#confirmar-propuesta') {
                    dialog.querySelector('#confirmar-propuesta [name="nombre"]')?.focus();
                }
            }

            document.querySelectorAll('[data-proposal-open]').forEach(link => {
                link.addEventListener('click', event => {
                    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    trigger = link;
                    open(link.hash);
                });
            });

            dialog.addEventListener('close', () => trigger?.focus());
            open(location.hash);
        })();
    </script>
@endpush
