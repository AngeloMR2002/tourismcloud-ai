@extends('layouts.app', ['title' => 'Configuración de IA'])

@section('content')
<main class="tc-workspace mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
    <h1 class="text-3xl font-bold text-slate-900">Configuración de IA</h1>
    <p class="mt-2 text-sm text-slate-600">Elige el proveedor principal, el respaldo y el modelo de cada proveedor habilitado.</p>

    @if(session('exito'))
        <p role="status" class="mt-5 rounded-xl bg-green-50 p-4 text-sm text-green-800">{{ session('exito') }}</p>
    @endif
    @if($errors->any())
        <ul role="alert" class="mt-5 list-inside list-disc rounded-xl bg-red-50 p-4 text-sm text-red-800">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if($configuracion === null)
        <p role="status" class="mt-5 rounded-xl bg-amber-50 p-4 text-sm text-amber-800">La configuración guardada requiere revisión. Selecciona proveedores y modelos autorizados para reemplazarla.</p>
    @endif

    <form method="POST" action="{{ route('plataforma.ia.configuracion.guardar') }}" class="tc-card mt-6 space-y-6 p-5 sm:p-7">
        @csrf
        @php($proveedores = ['gemini' => 'Gemini', 'openai' => 'OpenAI'])
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="space-y-1 text-sm font-semibold">Proveedor principal
                <select name="proveedor" class="tc-select" required>
                    <option value="">Selecciona un proveedor</option>
                    @foreach($proveedores as $id => $nombre)
                        <option value="{{ $id }}" @selected(old('proveedor', $configuracion['proveedor'] ?? null) === $id)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </label>
            <label class="space-y-1 text-sm font-semibold">Proveedor de respaldo
                <select name="respaldo" class="tc-select">
                    <option value="">Deshabilitado</option>
                    @foreach($proveedores as $id => $nombre)
                        <option value="{{ $id }}" @selected(old('respaldo', $configuracion['respaldo'] ?? null) === $id)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </label>
            @foreach($proveedores as $id => $nombre)
                <label class="space-y-1 text-sm font-semibold">Modelo de {{ $nombre }}
                    <select name="modelos[{{ $id }}]" class="tc-select">
                        <option value="">{{ empty($modelos[$id]) ? 'Sin modelos autorizados' : 'Selecciona un modelo' }}</option>
                        @foreach($modelos[$id] as $modelo)
                            <option value="{{ $modelo }}" @selected(old('modelos.'.$id, $configuracion['modelos'][$id] ?? null) === $modelo)>{{ $modelo }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
        <button class="tc-btn-primary" type="submit">Guardar configuración</button>
    </form>
</main>
@endsection
