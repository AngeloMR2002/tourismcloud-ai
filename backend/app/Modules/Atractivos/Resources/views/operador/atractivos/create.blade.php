@extends('layouts.app')

@section('title', __('operator_attractions.new_attraction'))

@section('content')
@if ($errors->any())
<div class="max-w-7xl mx-auto px-4 py-3 text-red-700" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

    {{-- ── Header ──────────────────────────────────────────────── --}}
    <div class="mb-8">
        <a href="{{ route('operador.atractivos.index') }}"
           class="inline-flex items-center gap-1.5 text-sm text-gray-400 hover:text-gray-600 mb-3 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            {{ __('operator_attractions.my_attractions') }}
        </a>
        <h1 style="font-family: var(--font-display); font-size: 1.75rem; font-weight: 800; color: #1a2232;">
            {{ __('operator_attractions.new_attraction') }}
        </h1>
    </div>

    {{-- ── Errores de validación ────────────────────────────────── --}}
    @if($errors->any())
        <div class="tc-alert-error mb-6">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div>
                <p class="font-semibold">{{ __('operator_attractions.validation_errors') }}</p>
                <ul class="mt-1 list-disc list-inside text-sm space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form method="POST"
          id="form-atractivo-create"
          action="{{ route('operador.atractivos.store') }}"
          enctype="multipart/form-data"
          class="space-y-6">
        @csrf

        {{-- ── Sección: Información básica ────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-5" style="color: var(--color-primary-700);">
                {{ __('operator_attractions.basic_information') }}
            </h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                {{-- Destino --}}
                <div class="sm:col-span-2">
                    <label for="destino_id" class="block text-sm font-semibold mb-1.5 text-gray-700">
                        {{ __('operator_attractions.destination') }} <span class="text-red-500">*</span>
                    </label>
                    <select id="destino_id" name="destino_id" class="tc-select" required>
                        <option value="">{{ __('operator_attractions.select_destination') }}</option>
                        @foreach($destinos as $d)
                            <option value="{{ $d->id }}" @selected(old('destino_id') == $d->id)>
                                {{ $d->nombre }}
                            </option>
                        @endforeach
                    </select>
                    @error('destino_id')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Nombre --}}
                <div class="sm:col-span-2">
                    <label for="nombre" class="block text-sm font-semibold mb-1.5 text-gray-700">
                        {{ __('operator_attractions.name') }} <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="nombre" name="nombre"
                           value="{{ old('nombre') }}"
                           placeholder="{{ __('operator_attractions.name_example') }}"
                           class="tc-input" maxlength="150" required>
                    @error('nombre')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Descripción --}}
                <div class="sm:col-span-2">
                    <label for="descripcion" class="block text-sm font-semibold mb-1.5 text-gray-700">
                        Descripción <span class="text-red-500">*</span>
                    </label>
                    <textarea id="descripcion" name="descripcion" rows="4"
                              placeholder="Describe el atractivo…"
                              class="tc-input resize-none" maxlength="5000" required>{{ old('descripcion') }}</textarea>
                    @error('descripcion')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Costo de entrada --}}
                <div>
                    <label for="costo_entrada" data-tc-money-label class="block text-sm font-semibold mb-1.5 text-gray-700">
                        {{ __('operator_attractions.admission_cost') }} <span class="text-red-500">*</span>
                    </label>
                    <input type="number" id="costo_entrada" name="costo_entrada" data-tc-money-input
                           value="{{ old('costo_entrada', 0) }}"
                           min="0" step="0.01"
                           class="tc-input" required>
                    <p class="text-xs text-gray-400 mt-1">{{ __('operator_attractions.free_hint') }}</p>
                    @error('costo_entrada')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Duración estimada --}}
                <div>
                    <label for="duracion_estimada_min" class="block text-sm font-semibold mb-1.5 text-gray-700">
                        {{ __('operator_attractions.estimated_duration_minutes') }}
                    </label>
                    <input type="number" id="duracion_estimada_min" name="duracion_estimada_min"
                           value="{{ old('duracion_estimada_min') }}"
                           min="1" max="14400"
                           placeholder="{{ __('operator_attractions.duration_example') }}"
                           class="tc-input">
                    @error('duracion_estimada_min')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Estado --}}
                <div>
                    <label for="estado" class="block text-sm font-semibold mb-1.5 text-gray-700">
                        {{ __('operator_attractions.status') }} <span class="text-red-500">*</span>
                    </label>
                    <select id="estado" name="estado" class="tc-select" required>
                        <option value="activo"   @selected(old('estado', 'activo') === 'activo')>{{ __('operator_attractions.active') }}</option>
                        <option value="inactivo" @selected(old('estado') === 'inactivo')>{{ __('operator_attractions.inactive') }}</option>
                    </select>
                    @error('estado')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                {{-- 📍 MAPA INTERACTIVO PARA SELECCIÓN DE COORDENADAS ════════════════════════ --}}
                <div class="sm:col-span-2 mt-4">
                    <label class="block text-sm font-semibold mb-1.5 text-gray-700">{{ __('operator_attractions.exact_map_location') }} <span class="text-red-500">*</span></label>
                    <p class="text-xs text-gray-400 mb-4">{{ __('operator_attractions.map_location_hint') }}</p>
                    
                    <!-- Contenedor del Mapa -->
                    <div class="relative w-full h-[450px] rounded-2xl overflow-hidden border border-gray-200 shadow-sm mb-4">
                        
                        <!-- Buscador Flotante sobre el Mapa -->
                        <div class="absolute top-4 left-4 z-10 w-11/12 max-w-sm">
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <svg class="h-5 w-5 text-[#16734f]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                </div>
                                <input type="text" id="map_search" placeholder="{{ __('operator_attractions.map_search_placeholder') }}" autocomplete="off"
                                    class="w-full pl-11 px-4 py-3.5 bg-white/95 backdrop-blur-md border border-gray-100 rounded-xl shadow-lg focus:ring-2 focus:ring-[#16734f]/50 focus:border-[#16734f] transition-all text-sm text-gray-800 placeholder-gray-400">
                            </div>
                            <!-- Lista de sugerencias de Google -->
                            <ul id="map_suggestions" class="absolute w-full bg-white rounded-xl shadow-xl mt-2 hidden max-h-60 overflow-y-auto border border-gray-100"></ul>
                        </div>
                        
                        <!-- Lienzo de Google Maps -->
                        <div id="interactive_form_map" class="w-full h-full bg-gray-50"></div>
                    </div>

                    <!-- Inputs de Coordenadas (Solo Lectura) -->
                    <div class="grid grid-cols-2 gap-4 bg-gray-50 p-4 rounded-xl border border-gray-100">
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 mb-1">{{ __('operator_attractions.selected_latitude') }}</label>
                            <input type="number" step="any" id="latitud_input" name="latitud" value="{{ old('latitud', '') }}" readonly required
                                class="w-full px-4 py-2 rounded-lg border-none bg-transparent text-gray-800 focus:outline-none font-mono text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-500 mb-1">{{ __('operator_attractions.selected_longitude') }}</label>
                            <input type="number" step="any" id="longitud_input" name="longitud" value="{{ old('longitud', '') }}" readonly required
                                class="w-full px-4 py-2 rounded-lg border-none bg-transparent text-gray-800 focus:outline-none font-mono text-sm">
                        </div>
                    </div>
                    <p id="error-ubicacion" class="text-red-500 text-xs mt-1 font-medium hidden">Debes seleccionar una ubicación en el mapa.</p>
                    @error('latitud') <p class="text-red-500 text-xs mt-1 font-medium">Debes seleccionar una ubicación en el mapa.</p> @enderror
                </div>
            </div>
        </div>

        {{-- ── Sección: Categorías ─────────────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-5" style="color: var(--color-primary-700);">
                Categorías de interés <span class="text-red-500">*</span>
            </h2>
            @if($categorias->isEmpty())
                <p class="text-sm text-gray-400">{{ __('operator_attractions.categories_unavailable') }}</p>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach($categorias as $cat)
                        <label class="flex items-center gap-2.5 cursor-pointer group">
                            <input type="checkbox" name="categorias[]" value="{{ $cat->id }}"
                                   {{ in_array($cat->id, old('categorias', [])) ? 'checked' : '' }}
                                   class="w-4 h-4 rounded"
                                   style="accent-color: var(--color-primary-500);">
                            <span class="text-sm text-gray-700 group-hover:text-gray-900">{{ $cat->nombre }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
            <p id="error-categorias" class="mt-2 text-xs text-red-500 hidden"></p>
            @error('categorias') <p class="mt-2 text-xs text-red-500">{{ $message }}</p> @enderror
        </div>

        {{-- ── Sección: Horarios semanales ────────────────────────── --}}
        <div class="tc-card p-6" id="horario-editor">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-2" style="color: var(--color-primary-700);">
                {{ __('operator_attractions.opening_hours') }}
            </h2>
            <p class="text-xs text-gray-400 mb-5">
                {{ __('operator_attractions.hours_hint') }}
            </p>

            @php
                $diasConfig = [
                    'lunes'     => __('operator_attractions.monday'),
                    'martes'    => __('operator_attractions.tuesday'),
                    'miercoles' => __('operator_attractions.wednesday'),
                    'jueves'    => __('operator_attractions.thursday'),
                    'viernes'   => __('operator_attractions.friday'),
                    'sabado'    => __('operator_attractions.saturday'),
                    'domingo'   => __('operator_attractions.sunday'),
                ];
                $horariosOld = old('horarios', []);
            @endphp

            <div class="space-y-2">
                @foreach($diasConfig as $clave => $nombre)
                    @php
                        $horarioDia = $horariosOld[$clave] ?? null;
                        $abierto    = old() ? (is_array($horarioDia) && !empty($horarioDia['abre'])) : true;
                        $abre       = $horarioDia['abre'] ?? '08:00';
                        $cierra     = $horarioDia['cierra'] ?? '17:00';
                    @endphp
                    <div class="flex items-center gap-3 px-4 py-3 rounded-xl transition-colors"
                         id="row-{{ $clave }}"
                         style="{{ $abierto ? 'background: var(--color-teal-light);' : 'background: #f3f4f6;' }}">

                        {{-- Toggle abierto/cerrado --}}
                        <label class="tc-toggle shrink-0" title="{{ $abierto ? __('operator_attractions.close') : __('operator_attractions.open') }} {{ $nombre }}">
                            <input type="checkbox"
                                   id="tog-{{ $clave }}"
                                   data-dia="{{ $clave }}"
                                   {{ $abierto ? 'checked' : '' }}
                                   onchange="toggleHorario('{{ $clave }}', this.checked)">
                            <span class="tc-toggle-track"></span>
                            <span class="tc-toggle-thumb"></span>
                        </label>

                        {{-- Nombre del día --}}
                        <span class="w-24 text-sm font-semibold shrink-0"
                              style="color: {{ $abierto ? 'var(--color-primary-700)' : '#9ca3af' }};" id="label-{{ $clave }}">
                            {{ $nombre }}
                        </span>

                        {{-- Inputs de hora (visibles y activos solo si abierto) --}}
                        <div id="times-{{ $clave }}"
                             class="flex items-center gap-3 flex-1 {{ $abierto ? '' : 'hidden' }}"
                             style="{{ $abierto ? 'display: flex;' : 'display: none;' }}">
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-xs text-gray-500">{{ __('operator_attractions.opens') }}</span>
                                <input type="time" id="abre-{{ $clave }}"
                                       name="horarios[{{ $clave }}][abre]"
                                       value="{{ $abre }}"
                                       {{ $abierto ? '' : 'disabled' }}
                                       class="tc-input text-sm"
                                       style="width: 110px;">
                            </div>
                            <span class="text-gray-300 text-sm shrink-0">→</span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-xs text-gray-500">{{ __('operator_attractions.closes') }}</span>
                                <input type="time" id="cierra-{{ $clave }}"
                                       name="horarios[{{ $clave }}][cierra]"
                                       value="{{ $cierra }}"
                                       {{ $abierto ? '' : 'disabled' }}
                                       class="tc-input text-sm"
                                       style="width: 110px;">
                            </div>
                        </div>

                        {{-- Etiqueta "Cerrado" cuando el día está desactivado --}}
                        <span id="closed-{{ $clave }}"
                              class="{{ $abierto ? 'hidden' : '' }} text-xs text-gray-400 flex-1"
                              style="{{ $abierto ? 'display: none;' : '' }}">
                            {{ __('operator_attractions.closed') }}
                        </span>

                        @error("horarios.{$clave}")
                            <p class="text-xs text-red-500">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ── Sección: Imágenes ───────────────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-5" style="color: var(--color-primary-700);">
                {{ __('operator_attractions.attraction_images') }}
            </h2>
            <div class="space-y-4">

                {{-- Imagen de portada --}}
                <div>
                    <label for="imagen_portada" class="block text-sm font-semibold mb-1.5 text-gray-700">
                        Imagen de portada <span class="text-red-500">*</span>
                    </label>
                    <div id="preview-portada-area" class="rounded-xl overflow-hidden mb-2" style="background: var(--color-teal-light, #e6f6f4); height: 130px; display: flex; align-items: center; justify-content: center;">
                        <div class="text-center">
                            <svg class="w-8 h-8 mx-auto mb-1" style="color: var(--color-primary-400, #2dd4bf);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2 2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <p class="text-xs" style="color: var(--color-primary-500, #16734f);">{{ __('operator_attractions.cover_preview') }}</p>
                        </div>
                    </div>
                    <input type="file" id="imagen_portada" name="imagen_portada"
                           accept="image/jpeg,image/png,image/webp,image/avif,.jfif,.jpg,.jpeg,.png,.webp,.avif"
                           required
                           class="tc-input text-sm file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700"
                           onchange="handlePortadaChange(this)">
                    <p class="text-xs text-gray-400 mt-1">PNG, JPG, WebP · Máx 2 MB · 1200×900px recomendado</p>
                    <p id="error-imagen-portada" class="mt-1 text-xs text-red-500 hidden"></p>
                    @error('imagen_portada') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                {{-- Galería adicional --}}
                <div>
                    <label for="galeria" class="block text-sm font-semibold mb-1.5 text-gray-700">
                        {{ __('operator_attractions.additional_gallery') }}
                    </label>
                    <input type="file" id="galeria" name="galeria[]"
                           accept="image/jpeg,image/png,image/webp,image/avif,.jfif,.jpg,.jpeg,.png,.webp,.avif"
                           multiple
                           class="tc-input text-sm file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700">
                    <p class="text-xs text-gray-400 mt-1">Hasta 5 imágenes · PNG, JPG, WebP · Máx 2 MB c/u</p>
                    <p id="error-galeria" class="mt-1 text-xs text-red-500 hidden"></p>
                    <p id="error-archivos-total" class="mt-2 text-xs text-red-500 font-medium hidden"></p>
                    <div id="preview-galeria" class="mt-3 hidden flex gap-2.5 overflow-x-auto pb-2 scrollbar-hide"></div>
                    @error('galeria') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- ── Botones de acción ───────────────────────────────────── --}}
        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('operador.atractivos.index') }}" class="tc-btn-outline">
                {{ __('operator_attractions.cancel') }}
            </a>
            <button type="submit" class="tc-btn-primary">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                {{ __('operator_attractions.create_attraction') }}
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    (g=>{var h,a,k,p="The Google Maps JavaScript API",c="google",l="importLibrary",q="__ib__",m=document,b=window;b=b[c]||(b[c]={});var d=b.maps||(b.maps={}),r=new Set,e=new URLSearchParams,u=()=>h||(h=new Promise(async(f,n)=>{await (a=m.createElement("script"));e.set("libraries",[...r]+"");for(k in g)e.set(k.replace(/[A-Z]/g,t=>"_"+t[0].toLowerCase()),g[k]);e.set("callback",c+".maps."+q);a.src=`https://maps.${c}apis.com/maps/api/js?`+e;d[q]=f;a.onerror=()=>h=n(Error(p+" could not load."));a.nonce=m.querySelector("script[nonce]")?.nonce||"";m.head.append(a)}));d[l]?console.warn(p+" only loads once. Ignoring:",g):d[l]=(f,...n)=>r.add(f)&&u().then(()=>d[l](f,...n))})({
        key: @json(config('services.google_maps.key')),
        v: "weekly",
        language: @json(app()->getLocale()),
        region: "PE"
    });

    async function initInteractiveFormMap() {
        const { Map } = await google.maps.importLibrary("maps");
        const { AdvancedMarkerElement } = await google.maps.importLibrary("marker");
        const { Place, AutocompleteSuggestion } = await google.maps.importLibrary("places");

        const latInput = document.getElementById('latitud_input');
        const lngInput = document.getElementById('longitud_input');
        const searchInput = document.getElementById('map_search');
        const suggestionsList = document.getElementById('map_suggestions');

        // Posición Inicial (Usa las de BD si existen (edit), o Lima/Perú por defecto)
        let initialLat = parseFloat(latInput.value) || -9.1900;
        let initialLng = parseFloat(lngInput.value) || -75.0152;
        let initialZoom = latInput.value ? 16 : 5; // Zoom alto si estamos editando, bajo si es nuevo

        const map = new Map(document.getElementById("interactive_form_map"), {
            center: { lat: initialLat, lng: initialLng },
            zoom: initialZoom,
            mapId: "DEMO_MAP_ID", // Obligatorio para AdvancedMarkers
            disableDefaultUI: false,
            streetViewControl: false, // Quitamos el muñequito
            mapTypeControl: false // Quitamos selector Satélite/Mapa
        });

        let marker = null;

        // Función para mover el PIN y actualizar los inputs
        function updateMarkerPosition(lat, lng) {
            if (!marker) {
                marker = new AdvancedMarkerElement({
                    map: map,
                    position: { lat, lng },
                    gmpDraggable: true, // ¡Permite arrastrar el pin libremente!
                    title: @json(__('operator_attractions.marker_drag_hint'))
                });
                
                // Escuchar el final del arrastre (Drop)
                marker.addListener('dragend', (event) => {
                    latInput.value = event.latLng.lat().toFixed(6);
                    lngInput.value = event.latLng.lng().toFixed(6);
                    var errUbicacion = document.getElementById('error-ubicacion');
                    if (errUbicacion) errUbicacion.classList.add('hidden');
                });
            } else {
                marker.position = { lat, lng };
            }
            
            latInput.value = lat.toFixed(6);
            lngInput.value = lng.toFixed(6);
            var errUbicacion = document.getElementById('error-ubicacion');
            if (errUbicacion) errUbicacion.classList.add('hidden');
        }

        // Si estamos en EDITAR y ya hay coordenadas, dibujar el pin de inmediato
        if (latInput.value && lngInput.value) {
            updateMarkerPosition(initialLat, initialLng);
        }

        // Evento 1: Clic en cualquier parte del mapa
        map.addListener('click', (event) => {
            const lat = event.latLng.lat();
            const lng = event.latLng.lng();
            updateMarkerPosition(lat, lng);
        });

        // Evento 2: Buscador inteligente de ubicaciones (Autocomplete 2025)
        searchInput.addEventListener('input', async function() {
            const query = this.value;
            if (query.length < 3) {
                suggestionsList.innerHTML = '';
                suggestionsList.classList.add('hidden');
                return;
            }

            try {
                const response = await AutocompleteSuggestion.fetchAutocompleteSuggestions({ input: query });
                const suggestions = response.suggestions;

                if (!suggestions || suggestions.length === 0) {
                    suggestionsList.classList.add('hidden');
                    return;
                }

                suggestionsList.innerHTML = '';
                
                // Pintar resultados
                suggestions.forEach(suggestion => {
                    const text = suggestion.placePrediction.text.text;
                    const placeId = suggestion.placePrediction.placeId;

                    const li = document.createElement('li');
                    li.className = 'px-4 py-3 hover:bg-gray-50 cursor-pointer text-sm text-gray-700 border-b border-gray-100 last:border-0 flex items-center gap-2';
                    li.innerHTML = `<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/></svg> ${text}`;
                    
                    // Al hacer clic en un resultado
                    li.addEventListener('click', async function() {
                        searchInput.value = text;
                        suggestionsList.classList.add('hidden');
                        
                        // Traer coordenadas
                        const place = new Place({ id: placeId });
                        await place.fetchFields({ fields: ['location'] });
                        
                        if (place.location) {
                            const lat = place.location.lat();
                            const lng = place.location.lng();
                            
                            // "Volar" hacia el lugar y clavar el pin
                            map.panTo({ lat, lng });
                            map.setZoom(17);
                            updateMarkerPosition(lat, lng);
                        }
                    });
                    suggestionsList.appendChild(li);
                });
                suggestionsList.classList.remove('hidden');
            } catch (e) {
                console.error(@json(__('operator_attractions.places_search_error')), e);
            }
        });

        // Ocultar buscador si hacen clic fuera
        document.addEventListener('click', (e) => {
            if (e.target !== searchInput && e.target !== suggestionsList) {
                suggestionsList.classList.add('hidden');
            }
        });
        
        // Evitar que el 'Enter' mande el formulario general por error
        searchInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') e.preventDefault();
        });
    }

    // Toggle de horario de atención
    function toggleHorario(dia, isChecked) {
        const row    = document.getElementById('row-' + dia);
        const times  = document.getElementById('times-' + dia);
        const closed = document.getElementById('closed-' + dia);
        const label  = document.getElementById('label-' + dia);
        const abre   = document.getElementById('abre-' + dia);
        const cierra = document.getElementById('cierra-' + dia);

        if (isChecked) {
            if (times) {
                times.classList.remove('hidden');
                times.classList.add('flex');
                times.style.display = 'flex';
            }
            if (closed) {
                closed.classList.add('hidden');
                closed.style.display = 'none';
            }
            if (abre) abre.disabled = false;
            if (cierra) cierra.disabled = false;
            if (row) row.style.background = 'var(--color-teal-light)';
            if (label) label.style.color = 'var(--color-primary-700)';
        } else {
            if (times) {
                times.classList.add('hidden');
                times.classList.remove('flex');
                times.style.display = 'none';
            }
            if (closed) {
                closed.classList.remove('hidden');
                closed.style.display = '';
            }
            if (abre) abre.disabled = true;
            if (cierra) cierra.disabled = true;
            if (row) row.style.background = '#f3f4f6';
            if (label) label.style.color = '#9ca3af';
        }
    }
    window.toggleHorario = toggleHorario;
    window.toggleDia = toggleHorario;

    document.addEventListener("DOMContentLoaded", function() {
        initInteractiveFormMap();
        ['lunes','martes','miercoles','jueves','viernes','sabado','domingo'].forEach(function(dia) {
            const tog = document.getElementById('tog-' + dia) || document.getElementById('toggle-' + dia);
            if (tog) {
                toggleHorario(dia, tog.checked);
            }
        });
    });

    // ── Validación de imágenes y archivos en el navegador ──────────
    var MAX_FILE_SIZE = 2000 * 1024; // 2.000 KB (2 MB)
    var MAX_TOTAL_SIZE = 7 * 1024 * 1024; // 7 MB
    var MAX_GALERIA_COUNT = 5;

    function esImagenValida(file) {
        if (!file) return false;
        var mime = (file.type || '').toLowerCase();
        var tiposMime = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];
        if (tiposMime.indexOf(mime) !== -1) {
            return true;
        }
        var ext = (file.name || '').split('.').pop().toLowerCase();
        return ['jpg', 'jpeg', 'png', 'webp', 'avif', 'jfif'].indexOf(ext) !== -1;
    }

    function mostrarErrorInput(idElemento, mensaje) {
        var el = document.getElementById(idElemento);
        if (!el) return;
        if (mensaje) {
            el.textContent = mensaje;
            el.classList.remove('hidden');
            el.style.display = 'block';
        } else {
            el.textContent = '';
            el.classList.add('hidden');
            el.style.display = 'none';
        }
    }

    function limpiarPreviewGaleria() {
        var previewContainer = document.getElementById('preview-galeria');
        if (previewContainer) {
            previewContainer.innerHTML = '';
            previewContainer.classList.add('hidden');
        }
    }

    function resetPreviewPortada() {
        var previewArea = document.getElementById('preview-portada-area');
        if (previewArea) {
            previewArea.innerHTML = '<div class="text-center">' +
                '<svg class="w-8 h-8 mx-auto mb-1" style="color: var(--color-primary-400, #2dd4bf);" fill="none" stroke="currentColor" viewBox="0 0 24 24">' +
                '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2 2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>' +
                '</svg>' +
                '<p class="text-xs" style="color: var(--color-primary-500, #00626A);">Vista previa de portada</p>' +
                '</div>';
        }
    }

    function validarPortadaInput(input) {
        mostrarErrorInput('error-imagen-portada', '');
        mostrarErrorInput('error-archivos-total', '');
        if (!input.files || input.files.length === 0) {
            return true;
        }
        var file = input.files[0];
        if (!esImagenValida(file)) {
            input.value = '';
            resetPreviewPortada();
            mostrarErrorInput('error-imagen-portada', 'La portada debe ser una imagen válida (JPG, PNG, WebP, AVIF o JFIF).');
            return false;
        }
        if (file.size > MAX_FILE_SIZE) {
            input.value = '';
            resetPreviewPortada();
            mostrarErrorInput('error-imagen-portada', 'La imagen de portada no puede superar 2 MB.');
            return false;
        }
        return true;
    }

    function validarGaleriaInput(input) {
        mostrarErrorInput('error-galeria', '');
        mostrarErrorInput('error-archivos-total', '');
        if (!input.files || input.files.length === 0) {
            return true;
        }
        if (input.files.length > MAX_GALERIA_COUNT) {
            input.value = '';
            limpiarPreviewGaleria();
            mostrarErrorInput('error-galeria', 'Puedes subir máximo 5 imágenes en la galería.');
            return false;
        }
        for (var i = 0; i < input.files.length; i++) {
            var file = input.files[i];
            if (!esImagenValida(file)) {
                input.value = '';
                limpiarPreviewGaleria();
                mostrarErrorInput('error-galeria', 'Cada archivo de la galería debe ser una imagen válida (JPG, PNG, WebP, AVIF o JFIF).');
                return false;
            }
            if (file.size > MAX_FILE_SIZE) {
                input.value = '';
                limpiarPreviewGaleria();
                mostrarErrorInput('error-galeria', 'Cada imagen de la galería no puede superar 2 MB.');
                return false;
            }
        }
        return true;
    }

    function calcularTotalBytesArchivos() {
        var total = 0;
        var p = document.getElementById('imagen_portada');
        if (p && p.files && p.files[0]) {
            total += p.files[0].size;
        }
        var g = document.getElementById('galeria');
        if (g && g.files) {
            for (var i = 0; i < g.files.length; i++) {
                total += g.files[i].size;
            }
        }
        return total;
    }

    function handlePortadaChange(input) {
        if (!validarPortadaInput(input)) {
            return;
        }
        if (calcularTotalBytesArchivos() > MAX_TOTAL_SIZE) {
            input.value = '';
            resetPreviewPortada();
            mostrarErrorInput('error-archivos-total', 'El tamaño total de portada y galería supera el límite de 7 MB. Reduce el tamaño de los archivos.');
            return;
        }
        previewPortada(input);
    }
    window.handlePortadaChange = handlePortadaChange;

    // Preview de galería (múltiples imágenes)
    var inputGaleriaAtr = document.getElementById('galeria') || document.querySelector('input[name="galeria[]"]');
    if (inputGaleriaAtr) {
        inputGaleriaAtr.addEventListener('change', function(e) {
            if (!validarGaleriaInput(this)) {
                return;
            }
            if (calcularTotalBytesArchivos() > MAX_TOTAL_SIZE) {
                this.value = '';
                limpiarPreviewGaleria();
                mostrarErrorInput('error-archivos-total', 'El tamaño total de portada y galería supera el límite de 7 MB. Reduce el tamaño de los archivos.');
                return;
            }

            var previewContainer = document.getElementById('preview-galeria');
            if (!previewContainer) {
                previewContainer = document.createElement('div');
                previewContainer.id = 'preview-galeria';
                previewContainer.className = 'mt-3 flex gap-2.5 overflow-x-auto pb-2 scrollbar-hide';
                this.parentNode.appendChild(previewContainer);
            }
            previewContainer.innerHTML = '';
            var files = Array.from(e.target.files).slice(0, 5);
            if (files.length === 0) {
                previewContainer.classList.add('hidden');
                return;
            }
            previewContainer.classList.remove('hidden');

            files.forEach(function(file) {
                var reader = new FileReader();
                reader.onload = function(evt) {
                    var imgWrap = document.createElement('div');
                    imgWrap.className = 'shrink-0 w-24 h-24 rounded-lg overflow-hidden border border-gray-200';
                    imgWrap.style.boxShadow = '0 2px 4px rgba(0,0,0,0.05)';

                    var img = document.createElement('img');
                    img.src = evt.target.result;
                    img.className = 'w-full h-full object-cover';

                    imgWrap.appendChild(img);
                    previewContainer.appendChild(imgWrap);
                };
                reader.readAsDataURL(file);
            });
        });
    }

    // Preview de portada
    function previewPortada(input) {
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function(e) {
                var previewArea = document.getElementById('preview-portada-area');
                if (previewArea) {
                    previewArea.innerHTML = '<img src="' + e.target.result + '" class="w-full h-full object-cover" alt="' + @json(__('operator_attractions.cover')) + '">';
                }
            };
            reader.readAsDataURL(input.files[0]);
        }
    }
    window.previewPortada = previewPortada;

    // Validación al enviar el formulario
    var formAtractivo = document.getElementById('form-atractivo-create') || document.querySelector('form');
    if (formAtractivo) {
        // Ocultar error de categorías al marcar alguna
        document.querySelectorAll('input[name="categorias[]"]').forEach(function(cb) {
            cb.addEventListener('change', function() {
                var errCat = document.getElementById('error-categorias');
                if (errCat && document.querySelectorAll('input[name="categorias[]"]:checked').length > 0) {
                    errCat.classList.add('hidden');
                }
            });
        });

        formAtractivo.addEventListener('submit', function(e) {
            // 1. Validar ubicación en el mapa
            var latInput = document.getElementById('latitud_input');
            var lngInput = document.getElementById('longitud_input');
            var latVal = latInput ? latInput.value.trim() : '';
            var lngVal = lngInput ? lngInput.value.trim() : '';
            var errUbicacion = document.getElementById('error-ubicacion');
            if (!latVal || !lngVal) {
                e.preventDefault();
                if (errUbicacion) {
                    errUbicacion.classList.remove('hidden');
                }
                var mapArea = document.getElementById('interactive_form_map') || latInput;
                if (mapArea) mapArea.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            } else if (errUbicacion) {
                errUbicacion.classList.add('hidden');
            }

            // 2. Validar al menos una categoría seleccionada
            var catChecked = document.querySelectorAll('input[name="categorias[]"]:checked');
            var errCat = document.getElementById('error-categorias');
            if (catChecked.length === 0) {
                e.preventDefault();
                if (errCat) {
                    errCat.textContent = 'Debes seleccionar al menos una categoría de interés.';
                    errCat.classList.remove('hidden');
                }
                var firstCat = document.querySelector('input[name="categorias[]"]') || errCat;
                if (firstCat) firstCat.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            } else if (errCat) {
                errCat.classList.add('hidden');
            }

            // 3. Validar imagen de portada obligatoria
            var portadaInput = document.getElementById('imagen_portada');
            if (!portadaInput || !portadaInput.files || portadaInput.files.length === 0) {
                e.preventDefault();
                mostrarErrorInput('error-imagen-portada', 'Debes seleccionar una imagen de portada.');
                if (portadaInput) portadaInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            if (!validarPortadaInput(portadaInput)) {
                e.preventDefault();
                portadaInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            // 4. Validar galería adicional si fue adjuntada
            var galeriaInput = document.getElementById('galeria') || document.querySelector('input[name="galeria[]"]');
            if (galeriaInput && !validarGaleriaInput(galeriaInput)) {
                e.preventDefault();
                galeriaInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            // 5. Validar peso total
            if (calcularTotalBytesArchivos() > MAX_TOTAL_SIZE) {
                e.preventDefault();
                mostrarErrorInput('error-archivos-total', 'El tamaño total de portada y galería supera el límite de 7 MB. Reduce el tamaño de los archivos.');
                var errEl = document.getElementById('error-archivos-total') || galeriaInput;
                if (errEl) errEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
        });
    }
</script>
@endpush

