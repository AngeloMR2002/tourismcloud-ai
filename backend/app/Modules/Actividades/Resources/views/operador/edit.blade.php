@extends('layouts.app', ['title' => __('operator.edit_activity')])

@section('content')
    <div class="tc-workspace max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10">
        <div class="tc-page-heading">
            <div>
                <a href="{{ route('operador.actividades.index') }}" class="text-sm font-semibold hover:underline" style="color: var(--color-primary-600);">← {{ __('operator.my_activities') }}</a>
                <h1>{{ __('operator.edit_activity') }}</h1>
                <p>{{ __('operator.edit_activity_intro') }}</p>
            </div>
        </div>

        @if(session('advertencia'))
            <div
                role="alert"
                class="mb-6 rounded-xl border border-amber-300 bg-amber-50 px-5 py-4 text-sm font-medium text-amber-900"
            >
                {{ session('advertencia') }}
            </div>
        @endif

        <form method="POST" action="{{ route('operador.actividades.update', $actividad->id) }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')
            @include('actividades::operador._form', ['actividad' => $actividad, 'destinos' => $destinos, 'submitLabel' => __('operator.save_changes')])
        </form>
    </div>
@endsection
