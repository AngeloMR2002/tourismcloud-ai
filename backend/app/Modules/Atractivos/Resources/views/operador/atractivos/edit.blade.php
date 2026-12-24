@extends('layouts.app')

@section('title', __('operator_attractions.edit_attraction'))

@section('panel-rol-label', __('operator_attractions.operator'))

@section('panel-sidebar-links')
    <a href="{{ route('operador.atractivos.index') }}"
       class="group/sidebar flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-150 mb-0.5 text-white shadow-sm"
       style="background: var(--color-primary-500);">
        <div class="shrink-0 transition-transform duration-150 group-hover/sidebar:scale-110">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
            </svg>
        </div>
        <span class="whitespace-pre group-hover/sidebar:translate-x-1 transition-transform duration-150">{{ __('operator_attractions.my_attractions') }}</span>
    </a>
@endsection

@section('content')
@if ($errors->any())
<div class="max-w-7xl mx-auto px-4 py-3 text-red-700" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    {{-- Back + Header --}}
    <div class="mb-6">
        <a href="{{ route('operador.atractivos.index') }}"
           class="inline-flex items-center gap-1.5 text-sm text-gray-400 hover:text-gray-600 mb-3 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            {{ __('operator_attractions.my_attractions') }}
        </a>
        <h1 style="font-family: var(--font-display); font-size: 1.625rem; font-weight: 800; color: #1a2232;">
            {{ __('operator_attractions.edit_attraction') }}
        </h1>
        <p class="text-sm text-gray-400 mt-0.5">{{ __('operator_attractions.edit_intro') }}</p>
    </div>

    @if($errors->any())
        <div class="tc-alert-error mb-5">
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div>
                <p class="font-semibold">{{ __('operator_attractions.validation_errors') }}</p>
                <ul class="mt-1 list-disc list-inside text-sm">
                    @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
                </ul>
            </div>
        </div>
    @endif

    <form method="POST" id="form-atractivo-edit" action="{{ route('operador.atractivos.update', $atractivo) }}"
          enctype="multipart/form-data" class="space-y-5">
        @csrf
        @method('PATCH')

        {{-- ── 1. Información básica ──────────────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-5" style="color: var(--color-primary-700);">
                {{ __('operator_attractions.basic_information') }}
            </h2>
            <div class="space-y-4">
                {{-- Nombre --}}
                <div>
                    <label class="block text-sm font-semibold mb-1.5 text-gray-700">{{ __('operator_attractions.attraction_name') }} <span class="text-red-500">*</span></label>
                    <input type="text" name="nombre" value="{{ old('nombre', $atractivo->nombre) }}"
                           placeholder="{{ __('operator_attractions.name_example') }}" class="tc-input" maxlength="150" required>
                    @error('nombre')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                {{-- Destino + Costo --}}
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-gray-700">{{ __('operator_attractions.destination') }} <span class="text-red-500">*</span></label>
                        <select name="destino_id" class="tc-select" required>
                            <option value="">{{ __('operator_attractions.select_a_destination') }}</option>
                            @foreach($destinos as $d)
                                <option value="{{ $d->id }}" @selected(old('destino_id', $atractivo->destino_id) == $d->id)>{{ $d->nombre }}</option>
                            @endforeach
                        </select>
                        @error('destino_id')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-gray-700">Costo de Entrada (S/) <span class="text-red-500">*</span></label>
                        <input type="number" name="costo_entrada" value="{{ old('costo_entrada', $atractivo->costo_entrada) }}"
                               step="0.01" min="0" placeholder="S/ 0.00" class="tc-input" required>
                        @error('costo_entrada')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- Duración + Estado --}}
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-gray-700">{{ __('operator_attractions.estimated_visit_duration') }}</label>
                        <div class="flex gap-2">
                            <input type="number" name="duracion_estimada_min"
                                   value="{{ old('duracion_estimada_min', $atractivo->duracion_estimada_min) }}"
                                   placeholder="120" min="1" class="tc-input flex-1">
                            <span class="inline-flex items-center px-3 py-2 rounded-lg border text-sm text-gray-500"
                                  style="border-color: #d1d5db; background: #f9fafb;">min</span>
                        </div>
                        @error('duracion_estimada_min')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1.5 text-gray-700">{{ __('operator_attractions.status') }} <span class="text-red-500">*</span></label>
                        <select name="estado" class="tc-select" required>
                            <option value="activo"   @selected(old('estado', $atractivo->estado) === 'activo')>{{ __('operator_attractions.active') }}</option>
                            <option value="inactivo" @selected(old('estado') === 'inactivo')>{{ __('operator_attractions.inactive') }}</option>
                        </select>
                    </div>
                </div>

                {{-- Descripción --}}
                <div>
                    <label class="block text-sm font-semibold mb-1.5 text-gray-700">Descripción <span class="text-red-500">*</span></label>
                    <textarea name="descripcion" rows="4" placeholder="Describe el atractivo…" class="tc-input resize-none" maxlength="5000" required>{{ old('descripcion', $atractivo->descripcion) }}</textarea>
                </div>
            </div>
        </div>

        {{-- ── 2. Categoría de interés ────────────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-1" style="color: var(--color-primary-700);">
                Categoría de Interés <span class="text-red-500">*</span>
            </h2>
            <p class="text-xs text-gray-400 mb-4">{{ __('operator_attractions.select_all_categories') }}</p>
            <div class="flex flex-wrap gap-2">
                @foreach($categorias as $cat)
                    @php $checked = in_array($cat->id, old('categorias', $atractivo->categorias->pluck('id')->toArray())); @endphp
                    <label class="cursor-pointer select-none">
                        <input type="checkbox" name="categorias[]" value="{{ $cat->id }}"
                               {{ $checked ? 'checked' : '' }} class="sr-only"
                               onchange="toggleChipAtractivoCat(this, '{{ $cat->id }}')">
                        <span class="inline-block text-sm font-medium px-4 py-1.5 rounded-full border transition-all"
                              style="{{ $checked
                                ? 'background-color: var(--color-primary-500, #16734f); color: #ffffff; border-color: var(--color-primary-500, #16734f);'
                                : 'background-color: #ffffff; color: #374151; border-color: #d1d5db;' }}"
                              id="chip-cat-{{ $cat->id }}">
                            {{ $cat->nombre }}
                        </span>
                    </label>
                @endforeach
            </div>
            <p id="error-categorias" class="mt-2 text-xs text-red-500 hidden"></p>
            @error('categorias')<p class="mt-2 text-xs text-red-500">{{ $message }}</p>@enderror
        </div>

        {{-- ── 3. Ubicación geográfica ────────────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-1" style="color: var(--color-primary-700);">
                {{ __('operator_attractions.geographic_location') }}
            </h2>
            <p class="text-xs text-gray-400 mb-4">{{ __('operator_attractions.map_location_hint') }}</p>
            
            {{-- 📍 MAPA INTERACTIVO PARA SELECCIÓN DE COORDENADAS ════════════════════════ --}}
            <div class="space-y-4">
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
                        <input type="number" step="any" id="latitud_input" name="latitud" value="{{ old('latitud', $atractivo->latitud) }}" readonly required
                            class="w-full px-4 py-2 rounded-lg border-none bg-transparent text-gray-800 focus:outline-none font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 mb-1">{{ __('operator_attractions.selected_longitude') }}</label>
                        <input type="number" step="any" id="longitud_input" name="longitud" value="{{ old('longitud', $atractivo->longitud) }}" readonly required
                            class="w-full px-4 py-2 rounded-lg border-none bg-transparent text-gray-800 focus:outline-none font-mono text-sm">
                    </div>
                </div>
                <p id="error-ubicacion" class="text-red-500 text-xs mt-1 font-medium hidden">Debes seleccionar una ubicación en el mapa.</p>
                @error('latitud') <p class="text-red-500 text-xs mt-1 font-medium">Debes seleccionar una ubicación en el mapa.</p> @enderror
            </div>
        </div>

        {{-- ── 4. Horario semanal de atención ────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-1" style="color: var(--color-primary-700);">
                {{ __('operator_attractions.weekly_hours') }}
            </h2>
            <p class="text-xs text-gray-400 mb-4">{{ __('operator_attractions.weekly_hours_hint') }}</p>

            @php
                $diasConf = [
                    'lunes' => __('operator_attractions.monday'),
                    'martes' => __('operator_attractions.tuesday'),
                    'miercoles' => __('operator_attractions.wednesday'),
                    'jueves' => __('operator_attractions.thursday'),
                    'viernes' => __('operator_attractions.friday'),
                    'sabado' => __('operator_attractions.saturday'),
                    'domingo' => __('operator_attractions.sunday'),
                ];
                $horariosOld = old('horarios', $atractivo->horarios);
            @endphp
            <div class="space-y-2">
                @foreach($diasConf as $k => $nombre)
                    @php
                        $hor    = $horariosOld[$k] ?? null;
                        $open   = is_array($hor) && !empty($hor['abre']) && !empty($hor['cierra']);
                        $abre   = $hor['abre']   ?? '08:00';
                        $cierra = $hor['cierra']  ?? '17:00';
                    @endphp
                    <div class="flex items-center gap-3 px-4 py-3 rounded-xl transition-colors"
                         id="row-{{ $k }}"
                         style="{{ $open ? 'background: var(--color-teal-light);' : 'background: #f3f4f6;' }}">
                        {{-- Toggle --}}
                        <label class="tc-toggle shrink-0" title="{{ $open ? __('operator_attractions.close') : __('operator_attractions.open') }} {{ $nombre }}">
                            <input type="checkbox" id="tog-{{ $k }}" {{ $open ? 'checked' : '' }}
                                   onchange="toggleHorario('{{ $k }}', this.checked)">
                            <span class="tc-toggle-track"></span>
                            <span class="tc-toggle-thumb"></span>
                        </label>

                        {{-- Nombre del día --}}
                        <span class="w-24 text-sm font-semibold shrink-0"
                              style="color: {{ $open ? 'var(--color-primary-700)' : '#9ca3af' }};" id="label-{{ $k }}">
                            {{ $nombre }}
                        </span>

                        {{-- Inputs de hora (visibles y activos solo cuando abierto) --}}
                        <div id="times-{{ $k }}" class="flex items-center gap-3 flex-1 {{ $open ? '' : 'hidden' }}"
                             style="{{ $open ? 'display: flex;' : 'display: none;' }}">
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-xs text-gray-500">{{ __('operator_attractions.opens') }}</span>
                                <input type="time" id="abre-{{ $k }}" name="horarios[{{ $k }}][abre]"
                                       value="{{ $abre }}" {{ $open ? '' : 'disabled' }} class="tc-input text-sm" style="width: 110px;">
                            </div>
                            <span class="text-gray-300 text-sm shrink-0">→</span>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-xs text-gray-500">{{ __('operator_attractions.closes') }}</span>
                                <input type="time" id="cierra-{{ $k }}" name="horarios[{{ $k }}][cierra]"
                                       value="{{ $cierra }}" {{ $open ? '' : 'disabled' }} class="tc-input text-sm" style="width: 110px;">
                            </div>
                        </div>

                        {{-- Label cuando cerrado --}}
                        <span id="closed-{{ $k }}" class="{{ $open ? 'hidden' : '' }} text-xs text-gray-400 flex-1"
                              style="{{ $open ? 'display: none;' : '' }}">
                            {{ __('operator_attractions.closed') }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ── 5. Imágenes del atractivo ─────────────────────────────── --}}
        <div class="tc-card p-6">
            <h2 class="text-sm font-bold uppercase tracking-wide mb-5" style="color: var(--color-primary-700);">
                {{ __('operator_attractions.attraction_images') }}
            </h2>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold mb-1.5 text-gray-700">{{ __('operator_attractions.cover_image') }}</label>
                    <div id="preview-portada-area" class="rounded-xl overflow-hidden mb-2" style="background: var(--color-teal-light); height: 130px; display: flex; align-items: center; justify-content: center;">
                        @if($atractivo->imagen_portada)
                            <img src="{{ $atractivo->portada_url }}" class="w-full h-full object-cover" alt="{{ __('operator_attractions.cover') }}">
                        @else
                            <div class="text-center">
                                <svg class="w-8 h-8 mx-auto mb-1" style="color: var(--color-primary-400);" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <p class="text-xs" style="color: var(--color-primary-500);">{{ __('operator_attractions.cover_preview') }}</p>
                            </div>
                        @endif
                    </div>
                    <input type="file" id="imagen_portada" name="imagen_portada" accept="image/jpeg,image/png,image/webp,image/avif,.jfif,.jpg,.jpeg,.png,.webp,.avif"
                           class="tc-input text-sm file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700"
                           onchange="handlePortadaChange(this)">
                    <p class="text-xs text-gray-400 mt-1">PNG, JPG, WebP · Máx 2 MB · 1200×900px recomendado</p>
                    <p id="error-imagen-portada" class="mt-1 text-xs text-red-500 hidden"></p>
                    @error('imagen_portada')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold mb-1.5 text-gray-700">Galería de imágenes adicional</label>
                    <input type="file" id="galeria" name="galeria[]" accept="image/jpeg,image/png,image/webp,image/avif,.jfif,.jpg,.jpeg,.png,.webp,.avif" multiple
                           class="tc-input text-sm file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-teal-50 file:text-teal-700">
                    <p class="text-xs text-gray-400 mt-1">Puedes agregar nuevas imágenes a la galería (PNG, JPG, WebP · Máx 2 MB c/u, hasta 5 imágenes en total).</p>
                    <p id="error-galeria" class="mt-1 text-xs text-red-500 hidden"></p>
                    <p id="error-archivos-total" class="mt-2 text-xs text-red-500 font-medium hidden"></p>
                    
                    {{-- Contenedor de la galería completa --}}
                    <div class="mt-3 space-y-3">
                        {{-- Imágenes ya guardadas --}}
                        <div id="wrapper-existing-gallery" class="{{ (!isset($atractivo) || $atractivo->imagenes->count() === 0) ? 'hidden' : '' }}">
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider mb-2">{{ __('operator_attractions.saved_images') }}</p>
                            <div class="flex gap-2.5 overflow-x-auto pb-2 scrollbar-hide" id="existing-gallery">
                                @if(isset($atractivo))
                                    @foreach($atractivo->imagenes as $img)
                                        <div class="shrink-0 w-24 h-24 rounded-lg overflow-hidden border border-gray-200 relative group transition-all" id="img-container-{{ $img->id }}" style="box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                                            <img src="{{ $img->url }}" class="w-full h-full object-cover" alt="{{ __('operator_attractions.saved_images') }}">
                                            <button type="button" onclick="eliminarImagen({{ $img->id }})" 
                                                    class="absolute top-1 right-1 bg-red-500 hover:bg-red-600 text-white rounded-full p-1 opacity-90 group-hover:opacity-100 shadow transition-opacity" title="{{ __('operator_attractions.delete_image') }}">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                            </button>
                                        </div>
                                    @endforeach
                                @endif
                            </div>
                        </div>

                        {{-- Nuevas imágenes seleccionadas para agregar --}}
                        <div id="new-uploads-section" class="hidden">
                            <p class="text-xs font-semibold text-teal-700 uppercase tracking-wider mb-2">{{ __('operator_attractions.new_images') }}</p>
                            <div class="flex gap-2.5 overflow-x-auto pb-2 scrollbar-hide" id="preview-nuevas-imagenes"></div>
                        </div>
                    </div>

                    <!-- Contenedor para IDs de imágenes a eliminar -->
                    <div id="eliminar-inputs"></div>
                    @error('galeria')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        {{-- Botones --}}
        <div class="flex items-center justify-end gap-3 pb-4">
            <a href="{{ route('operador.atractivos.index') }}"
               class="tc-btn-outline">{{ __('operator_attractions.cancel') }}</a>
            <button type="submit" class="tc-btn-primary">
                {{ __('operator_attractions.save_changes') }}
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

    // ── Chips categoría (Interés) ──
    function toggleChipAtractivoCat(cb, id) {
        var span = document.getElementById('chip-cat-' + id);
        if (!span && cb && cb.closest) {
            span = cb.closest('label') ? cb.closest('label').querySelector('span') : null;
        }
        if (!span) return;
        if (cb.checked) {
            span.style.backgroundColor = 'var(--color-primary-500, #16734f)';
            span.style.color           = '#ffffff';
            span.style.borderColor     = 'var(--color-primary-500, #16734f)';
        } else {
            span.style.backgroundColor = '#ffffff';
            span.style.color           = '#374151';
            span.style.borderColor     = '#d1d5db';
        }
    }
    window.toggleChipAtractivoCat = toggleChipAtractivoCat;

    // Delegación global inmediata
    document.addEventListener('change', function(e) {
        if (e.target && e.target.name === 'categorias[]') {
            toggleChipAtractivoCat(e.target, e.target.value);
        }
    });

    document.addEventListener("DOMContentLoaded", function() {
        try {
            initInteractiveFormMap();
        } catch(err) {
            console.warn("Map init:", err);
        }

        ['lunes','martes','miercoles','jueves','viernes','sabado','domingo'].forEach(function(dia) {
            const tog = document.getElementById('tog-' + dia);
            if (tog) {
                toggleHorario(dia, tog.checked);
            }
        });

        // Asegurar estado visual inicial
        document.querySelectorAll('input[type="checkbox"][name="categorias[]"]').forEach(function(cb) {
            toggleChipAtractivoCat(cb, cb.value);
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

    function contarImagenesExistentes() {
        var items = document.querySelectorAll('#existing-gallery [id^="img-container-"]');
        var count = 0;
        for (var i = 0; i < items.length; i++) {
            if (items[i].style.display !== 'none' && !items[i].classList.contains('deleted-img')) {
                count++;
            }
        }
        return count;
    }

    function limpiarPreviewNuevasImagenes() {
        var section = document.getElementById('new-uploads-section');
        var previewContainer = document.getElementById('preview-nuevas-imagenes');
        if (previewContainer) previewContainer.innerHTML = '';
        if (section) section.classList.add('hidden');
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
            mostrarErrorInput('error-imagen-portada', 'La portada debe ser una imagen válida (JPG, PNG, WebP, AVIF o JFIF).');
            return false;
        }
        if (file.size > MAX_FILE_SIZE) {
            input.value = '';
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
        var existingCount = contarImagenesExistentes();
        var totalCount = existingCount + input.files.length;
        if (totalCount > MAX_GALERIA_COUNT) {
            input.value = '';
            limpiarPreviewNuevasImagenes();
            var msg = existingCount > 0
                ? 'Puedes subir máximo ' + Math.max(0, MAX_GALERIA_COUNT - existingCount) + ' imagen(es) adicional(es) en la galería (tienes ' + existingCount + ' ya guardada' + (existingCount > 1 ? 's' : '') + ').'
                : 'Puedes subir máximo 5 imágenes en la galería.';
            mostrarErrorInput('error-galeria', msg);
            return false;
        }
        for (var i = 0; i < input.files.length; i++) {
            var file = input.files[i];
            if (!esImagenValida(file)) {
                input.value = '';
                limpiarPreviewNuevasImagenes();
                mostrarErrorInput('error-galeria', 'Cada archivo de la galería debe ser una imagen válida (JPG, PNG, WebP, AVIF o JFIF).');
                return false;
            }
            if (file.size > MAX_FILE_SIZE) {
                input.value = '';
                limpiarPreviewNuevasImagenes();
                mostrarErrorInput('error-galeria', 'Cada imagen de la galería no puede superar 2 MB.');
                return false;
            }
        }
        return true;
    }

    function calcularTotalBytesArchivos() {
        var total = 0;
        var p = document.getElementById('imagen_portada') || document.querySelector('input[name="imagen_portada"]');
        if (p && p.files && p.files[0]) {
            total += p.files[0].size;
        }
        var g = document.getElementById('galeria') || document.querySelector('input[name="galeria[]"]');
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
            mostrarErrorInput('error-archivos-total', 'El tamaño total de portada y galería supera el límite de 7 MB. Reduce el tamaño de los archivos.');
            return;
        }
        previewPortada(input);
    }
    window.handlePortadaChange = handlePortadaChange;

    // Preview de nuevas imágenes adicionales
    var inputGaleriaAtr = document.getElementById('galeria') || document.querySelector('input[name="galeria[]"]');
    if (inputGaleriaAtr) {
        inputGaleriaAtr.addEventListener('change', function(e) {
            if (!validarGaleriaInput(this)) {
                return;
            }
            if (calcularTotalBytesArchivos() > MAX_TOTAL_SIZE) {
                this.value = '';
                limpiarPreviewNuevasImagenes();
                mostrarErrorInput('error-archivos-total', 'El tamaño total de portada y galería supera el límite de 7 MB. Reduce el tamaño de los archivos.');
                return;
            }

            var section = document.getElementById('new-uploads-section');
            var previewContainer = document.getElementById('preview-nuevas-imagenes');
            if (!previewContainer || !section) return;

            previewContainer.innerHTML = '';
            var files = Array.from(e.target.files).slice(0, 5);

            if (files.length === 0) {
                section.classList.add('hidden');
                return;
            }

            section.classList.remove('hidden');

            files.forEach(function(file) {
                var reader = new FileReader();
                reader.onload = function(evt) {
                    var imgWrap = document.createElement('div');
                    imgWrap.className = 'shrink-0 w-24 h-24 rounded-lg overflow-hidden border-2 border-dashed border-teal-500 relative';
                    imgWrap.style.boxShadow = '0 2px 4px rgba(0,0,0,0.05)';

                    var img = document.createElement('img');
                    img.src = evt.target.result;
                    img.className = 'w-full h-full object-cover';

                    var badge = document.createElement('span');
                    badge.className = 'absolute bottom-1 left-1 bg-teal-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded shadow';
                    badge.textContent = @json(__('operator_attractions.new_image'));

                    imgWrap.appendChild(img);
                    imgWrap.appendChild(badge);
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
    var formAtractivoEdit = document.getElementById('form-atractivo-edit') || document.querySelector('form');
    if (formAtractivoEdit) {
        document.querySelectorAll('input[name="categorias[]"]').forEach(function(cb) {
            cb.addEventListener('change', function() {
                var errCat = document.getElementById('error-categorias');
                if (errCat && document.querySelectorAll('input[name="categorias[]"]:checked').length > 0) {
                    errCat.classList.add('hidden');
                }
            });
        });

        formAtractivoEdit.addEventListener('submit', function(e) {
            // 1. Validar ubicación
            var latInput = document.getElementById('latitud_input');
            var lngInput = document.getElementById('longitud_input');
            var latVal = latInput ? latInput.value.trim() : '';
            var lngVal = lngInput ? lngInput.value.trim() : '';
            var errUbicacion = document.getElementById('error-ubicacion');
            if (!latVal || !lngVal) {
                e.preventDefault();
                if (errUbicacion) errUbicacion.classList.remove('hidden');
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

            var portadaInput = document.getElementById('imagen_portada') || document.querySelector('input[name="imagen_portada"]');
            if (portadaInput && !validarPortadaInput(portadaInput)) {
                e.preventDefault();
                portadaInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            var galeriaInput = document.getElementById('galeria') || document.querySelector('input[name="galeria[]"]');
            if (galeriaInput && !validarGaleriaInput(galeriaInput)) {
                e.preventDefault();
                galeriaInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }

            if (calcularTotalBytesArchivos() > MAX_TOTAL_SIZE) {
                e.preventDefault();
                mostrarErrorInput('error-archivos-total', 'El tamaño total de portada y galería supera el límite de 7 MB. Reduce el tamaño de los archivos.');
                var errEl = document.getElementById('error-archivos-total') || galeriaInput;
                if (errEl) errEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
        });
    }

    // Eliminar imagen de galería (vía AJAX)
    function eliminarImagen(id) {
        if (!confirm(@json(__('operator_attractions.delete_image_confirm')))) {
            return;
        }

        var container = document.getElementById('img-container-' + id);
        if (container) {
            container.style.opacity = '0.3';
            container.style.pointerEvents = 'none';
        }

        function noConfirmada() {
            if (container) {
                container.style.opacity = '';
                container.style.pointerEvents = '';
            }
            var errorGaleria = document.getElementById('error-galeria');
            if (errorGaleria) {
                errorGaleria.textContent = @json(__('operator_attractions.image_delete_unconfirmed'));
                errorGaleria.classList.remove('hidden');
            }
        }

        var urlDelete = '{{ url("operador/atractivos/" . $atractivo->id . "/imagenes") }}/' + id;
        fetch(urlDelete, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        })
        .then(function(res) {
            if (res.ok) {
                if (container) {
                    container.remove();
                    var remaining = document.querySelectorAll('#existing-gallery [id^="img-container-"]').length;
                    if (remaining === 0) {
                        var wrapper = document.getElementById('wrapper-existing-gallery');
                        if (wrapper) wrapper.classList.add('hidden');
                    }
                }
            } else {
                noConfirmada();
            }
        })
        .catch(function() {
            noConfirmada();
        });
    }
    window.eliminarImagen = eliminarImagen;
</script>
@endpush
