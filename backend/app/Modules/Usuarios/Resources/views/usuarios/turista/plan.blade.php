@extends('layouts.app', ['title' => __('tourist_plan.title')])

@php
    $vigente = $turista->planVigente();
    $precio = number_format(\App\Modules\Usuarios\Models\Usuario::PRECIO_PRO, 2);
    $estado = $turista->mp_suscripcion_estado;
@endphp

@section('content')
<div class="tc-workspace max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="tc-page-heading">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('tourist_plan.title') }}</h1>
        <p class="text-sm text-gray-500">{{ __('tourist_plan.subtitle') }}</p>
    </div>

    {{-- El plan se cobra en soles: el selector de moneda no cambia estos importes; el dólar va solo como referencia. --}}
    <section class="tc-card border border-gray-100 p-6 sm:p-8" aria-labelledby="plan-titulo" data-tc-currency-ignore>
        <div class="flex flex-col gap-6 md:flex-row md:items-start md:justify-between">
            <div>
                <h2 id="plan-titulo" class="text-lg font-semibold text-gray-900">
                    {{ __('tourist_plan.current') }}:
                    <span @class(['text-emerald-700' => $vigente === 'pro'])>{{ __('tourist_plan.plans.'.$vigente) }}</span>
                </h2>
                @if($vigente === 'pro')
                    <p class="mt-1 text-sm text-gray-700">{{ __('tourist_plan.expires', ['date' => $turista->plan_vence_el->format('d/m/Y')]) }}</p>
                @elseif($turista->proVencido())
                    <p class="mt-1 text-sm text-amber-700">{{ __('tourist_plan.expired', ['date' => $turista->plan_vence_el->format('d/m/Y')]) }}</p>
                @endif

                <p class="mt-4 text-sm font-medium text-gray-800">{{ __('tourist_plan.usage', ['count' => $usadas, 'limit' => $limite]) }}</p>
                <div class="mt-2 h-2 w-full max-w-xs overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $limite }}" aria-valuenow="{{ min($usadas, $limite) }}" aria-label="{{ __('tourist_plan.usage', ['count' => $usadas, 'limit' => $limite]) }}">
                    <div @class(['h-full rounded-full', 'bg-amber-500' => $restantes === 0, 'bg-emerald-600' => $restantes > 0]) style="width: {{ $limite > 0 ? min(100, intdiv(100 * $usadas, $limite)) : 0 }}%"></div>
                </div>
                <p @class(['mt-2 text-sm', 'text-amber-700' => $restantes === 0, 'text-gray-600' => $restantes > 0])>{{ trans_choice('tourist_plan.remaining', $restantes, ['count' => $restantes]) }}</p>
                <p class="mt-1 text-xs text-gray-500">{{ __('tourist_plan.renews', ['date' => $renovacion]) }}</p>
                <p class="mt-3 text-xs text-gray-500">{{ __('tourist_plan.compare', ['free' => \App\Modules\Itinerarios\Services\CuotaSemanalIA::LIMITE['gratis'], 'pro' => \App\Modules\Itinerarios\Services\CuotaSemanalIA::LIMITE['pro'], 'price' => $precio]) }}</p>

                @if($estado)
                    <p class="mt-4 text-sm text-gray-700">
                        {{ __('company_plan.subscription') }}:
                        <span @class([
                            'rounded-full px-2 py-0.5 text-xs font-semibold',
                            'bg-emerald-100 text-emerald-800' => $estado === 'authorized',
                            'bg-amber-100 text-amber-800' => in_array($estado, ['pending', 'paused'], true),
                            'bg-gray-100 text-gray-700' => $estado === 'cancelled',
                        ])>{{ __('company_plan.statuses.'.$estado) }}</span>
                        @if($estado === 'authorized' && $turista->mp_proximo_cobro_el)
                            · {{ __('company_plan.next_charge', ['date' => $turista->mp_proximo_cobro_el->format('d/m/Y')]) }}
                        @endif
                    </p>
                    @if($estado === 'pending')
                        <p class="mt-1 text-xs text-amber-700">{{ __('company_plan.pending_hint') }}</p>
                    @elseif($estado === 'cancelled' && $vigente === 'pro')
                        <p class="mt-1 text-xs text-gray-500">{{ __('company_plan.cancelled_hint') }}</p>
                    @endif
                @endif
            </div>

            <div class="w-full max-w-sm">
                @if($turista->tieneSuscripcionActiva())
                    <form method="POST" action="{{ route('turista.plan.cancelar') }}" onsubmit="return confirm(@js(__('company_plan.cancel_confirm')));">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tc-btn-danger">{{ __('company_plan.cancel_button') }}</button>
                    </form>
                @elseif(! $pagoDisponible)
                    <p class="rounded-xl bg-gray-50 p-3 text-xs text-gray-600">{{ __('company_plan.payment_unavailable') }}</p>
                @else
                    <form method="POST" action="{{ route('turista.plan.suscribir') }}" class="space-y-3">
                        @csrf
                        <div>
                            <label for="correo_pago" class="block text-xs font-medium text-gray-700 mb-1">{{ __('company_plan.payer_email') }}</label>
                            <input id="correo_pago" type="email" name="correo_pago" required maxlength="150" class="tc-input"
                                   value="{{ old('correo_pago', $turista->email) }}" aria-describedby="correo-pago-ayuda">
                            <p id="correo-pago-ayuda" class="text-xs text-gray-500 mt-1">{{ __('company_plan.payer_email_hint') }}</p>
                            @error('correo_pago') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="tc-btn-primary">{{ __('tourist_plan.subscribe_button', ['price' => $precio]) }}</button>
                        <p class="text-xs text-gray-500" data-tc-usd-reference="{{ $precio }}" hidden></p>
                        <p class="text-xs text-gray-500">{{ __('company_plan.subscribe_hint') }} {{ __('company_plan.charged_in_soles') }}</p>
                    </form>
                @endif
            </div>
        </div>
    </section>
</div>
@endsection
