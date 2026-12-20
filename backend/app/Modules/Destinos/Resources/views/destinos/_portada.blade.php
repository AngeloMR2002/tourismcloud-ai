{{-- Portada del destino: se muestra en la tarjeta del destino en la portada del portal de la empresa. --}}
@php($portadaActual = isset($destino) ? $destino->portada_url : null)
<div class="md:col-span-2">
    <span class="block text-sm font-medium text-gray-700 mb-1">{{ __('admin_destinations.cover') }}</span>
    <p class="text-xs text-gray-500 mb-3">{{ __('admin_destinations.cover_hint') }}</p>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
        <div class="flex h-32 w-full shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-gray-50 text-sm text-gray-500 sm:w-56">
            @if($portadaActual)
                <img id="destino-portada-preview" src="{{ $portadaActual }}" alt="{{ __('admin_destinations.current_cover_of', ['name' => $destino->nombre]) }}" class="h-full w-full object-cover">
            @else
                <img id="destino-portada-preview" src="" alt="{{ __('admin_destinations.cover_preview') }}" class="h-full w-full object-cover hidden">
                <span id="destino-portada-placeholder">{{ __('admin_destinations.no_cover') }}</span>
            @endif
        </div>
        <div class="space-y-3">
            <label for="imagen_portada" class="block text-sm font-medium text-gray-700">{{ __('admin_destinations.select_image') }}</label>
            <input id="imagen_portada" name="imagen_portada" type="file" accept="image/jpeg,image/png,image/webp" class="tc-input w-full">
            @error('imagen_portada') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            @if($portadaActual)
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="quitar_portada" value="0">
                    <input type="checkbox" name="quitar_portada" value="1" @checked(old('quitar_portada')) class="rounded border-gray-300 text-[#16734f] focus:ring-[#16734f]">
                    {{ __('admin_destinations.remove_cover') }}
                </label>
            @endif
        </div>
    </div>
</div>
<script>
    document.getElementById('imagen_portada').addEventListener('change', function (event) {
        const archivo = event.target.files?.[0];
        if (!archivo) { return; }
        const preview = document.getElementById('destino-portada-preview');
        if (preview.dataset.urlTemporal) { URL.revokeObjectURL(preview.dataset.urlTemporal); }
        preview.dataset.urlTemporal = URL.createObjectURL(archivo);
        preview.src = preview.dataset.urlTemporal;
        preview.classList.remove('hidden');
        document.getElementById('destino-portada-placeholder')?.classList.add('hidden');
    });
</script>
