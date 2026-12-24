@php
    $vigente = $empresa->planVigente();
    $precio = \App\Modules\Usuarios\Models\Organizacion::PRECIO_PRO;
    $estado = $empresa->mp_suscripcion_estado;
@endphp
{{-- El plan se cobra en soles: el selector de moneda no cambia estos importes; el dólar va solo como referencia. --}}
<section class="tc-card border border-gray-100 p-6 sm:p-8 mb-6" aria-labelledby="plan-titulo" data-tc-currency-ignore>
    <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
        <div>
            <h2 id="plan-titulo" class="text-lg font-semibold text-gray-900">{{ __('company_plan.title') }}</h2>
            <p class="mt-1 text-sm text-gray-700">
                {{ __('company_plan.current') }}:
                <span @class(['font-semibold', 'text-emerald-700' => $vigente === 'pro'])>{{ __('company_plan.plans.'.$vigente) }}</span>
                @if($vigente === 'pro')
                    · {{ __('company_plan.expires', ['date' => $empresa->plan_vence_el->format('d/m/Y')]) }}
                @endif
            </p>
            @if($empresa->proVencido())
                <p class="mt-1 text-sm text-amber-700">{{ __('company_plan.expired', ['date' => $empresa->plan_vence_el->format('d/m/Y')]) }}</p>
            @endif
            <p @class(['mt-1 text-sm', 'text-amber-700' => $personalActivo >= $empresa->limitePersonal(), 'text-gray-600' => $personalActivo < $empresa->limitePersonal()])>
                {{ __('company_plan.staff_usage', ['count' => $personalActivo, 'limit' => $empresa->limitePersonal()]) }}
            </p>
            <p class="mt-1 text-xs text-gray-500">{{ __('company_plan.compare', ['free' => \App\Modules\Usuarios\Models\Organizacion::LIMITE_PERSONAL['gratis'], 'pro' => \App\Modules\Usuarios\Models\Organizacion::LIMITE_PERSONAL['pro'], 'price' => $precio]) }}</p>
            @if($estado)
                <p class="mt-3 text-sm text-gray-700">
                    {{ __('company_plan.subscription') }}:
                    <span @class([
                        'rounded-full px-2 py-0.5 text-xs font-semibold',
                        'bg-emerald-100 text-emerald-800' => $estado === 'authorized',
                        'bg-amber-100 text-amber-800' => in_array($estado, ['pending', 'paused'], true),
                        'bg-gray-100 text-gray-700' => $estado === 'cancelled',
                    ])>{{ __('company_plan.statuses.'.$estado) }}</span>
                    @if($estado === 'authorized' && $empresa->mp_proximo_cobro_el)
                        · {{ __('company_plan.next_charge', ['date' => $empresa->mp_proximo_cobro_el->format('d/m/Y')]) }}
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
            @if($editaSlug)
                <p class="rounded-xl bg-gray-50 p-3 text-xs text-gray-600">{{ __('company_plan.platform_hint') }}</p>
            @elseif($empresa->tieneSuscripcionActiva())
                <form method="POST" action="{{ route('admin.empresa.plan.cancelar') }}" onsubmit="return confirm(@js(__('company_plan.cancel_confirm')));">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tc-btn-danger">{{ __('company_plan.cancel_button') }}</button>
                </form>
            @elseif(! $pagoDisponible)
                <p class="rounded-xl bg-gray-50 p-3 text-xs text-gray-600">{{ __('company_plan.payment_unavailable') }}</p>
            @else
                <form method="POST" action="{{ route('admin.empresa.plan.suscribir') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label for="correo_pago" class="block text-xs font-medium text-gray-700 mb-1">{{ __('company_plan.payer_email') }}</label>
                        <input id="correo_pago" type="email" name="correo_pago" required maxlength="150" class="tc-input"
                               value="{{ old('correo_pago', auth()->user()->email) }}" aria-describedby="correo-pago-ayuda">
                        <p id="correo-pago-ayuda" class="text-xs text-gray-500 mt-1">{{ __('company_plan.payer_email_hint') }}</p>
                        @error('correo_pago') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="tc-btn-primary">{{ __('company_plan.subscribe_button', ['price' => $precio]) }}</button>
                    <p class="text-xs text-gray-500" data-tc-usd-reference="{{ $precio }}" hidden></p>
                    <p class="text-xs text-gray-500">{{ __('company_plan.subscribe_hint') }} {{ __('company_plan.charged_in_soles') }}</p>
                </form>
            @endif
        </div>
    </div>
</section>
