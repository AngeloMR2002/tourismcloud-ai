@props([
    'id',
    'titulo',
    'mensaje',
    'accion',
    'metodo' => 'POST',
    'confirmar',
    'volver' => __('ui.go_back'),
    'peligro' => true,
])
{{-- Ventana de confirmación centrada para una acción de formulario; reemplaza al confirm() del navegador. --}}
<dialog id="{{ $id }}" class="tc-dialog" aria-labelledby="{{ $id }}-titulo" aria-describedby="{{ $id }}-mensaje">
    <form method="POST" action="{{ $accion }}" class="p-6">
        @csrf
        @if(strtoupper($metodo) !== 'POST')
            @method($metodo)
        @endif
        <div class="flex items-start gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full {{ $peligro ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}" aria-hidden="true">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
            </span>
            <div class="min-w-0">
                <h2 id="{{ $id }}-titulo" class="text-lg font-bold text-slate-900">{{ $titulo }}</h2>
                <p id="{{ $id }}-mensaje" class="mt-1 text-sm text-slate-600">{{ $mensaje }}</p>
            </div>
        </div>
        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
            <button type="button" class="tc-btn-outline justify-center" onclick="this.closest('dialog').close()" autofocus>{{ $volver }}</button>
            <button type="submit" class="justify-center rounded-lg px-4 py-2.5 text-sm font-semibold text-white transition {{ $peligro ? 'bg-red-700 hover:bg-red-800' : 'bg-primary-600 hover:bg-primary-700' }}">{{ $confirmar }}</button>
        </div>
    </form>
</dialog>
