@php($vigente = $empresa->planVigente())
<section class="tc-card border border-gray-100 p-6 sm:p-8 mb-6" aria-labelledby="plan-titulo">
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
            <p class="mt-1 text-xs text-gray-500">{{ __('company_plan.compare', ['free' => \App\Modules\Usuarios\Models\Organizacion::LIMITE_PERSONAL['gratis'], 'pro' => \App\Modules\Usuarios\Models\Organizacion::LIMITE_PERSONAL['pro'], 'price' => \App\Modules\Usuarios\Models\Organizacion::PRECIO_PRO]) }}</p>
        </div>

        @if($editaSlug)
            <form method="POST" action="{{ route('plataforma.empresas.plan', $empresa) }}" class="w-full max-w-sm space-y-3 rounded-xl bg-gray-50 p-4">
                @csrf
                @method('PATCH')
                <p class="text-sm font-semibold text-gray-900">{{ __('company_plan.manage') }}</p>
                @if($empresa->pro_solicitado_at)
                    <p class="text-xs text-amber-800">{{ __('company_plan.requested_on', ['date' => $empresa->pro_solicitado_at->format('d/m/Y')]) }}</p>
                @endif
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="plan" class="block text-xs font-medium text-gray-700 mb-1">{{ __('company_plan.title') }}</label>
                        <select id="plan" name="plan" class="tc-select">
                            @foreach(\App\Modules\Usuarios\Models\Organizacion::PLANES as $plan)
                                <option value="{{ $plan }}" @selected(old('plan', $empresa->plan) === $plan)>{{ __('company_plan.plans.'.$plan) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="plan_vence_el" class="block text-xs font-medium text-gray-700 mb-1">{{ __('company_plan.expires_label') }}</label>
                        <input id="plan_vence_el" type="date" name="plan_vence_el" min="{{ now()->toDateString() }}"
                               value="{{ old('plan_vence_el', $empresa->plan_vence_el?->toDateString() ?? now()->addMonth()->toDateString()) }}" class="tc-input">
                    </div>
                </div>
                @error('plan') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                @error('plan_vence_el') <p class="text-red-500 text-xs">{{ $message }}</p> @enderror
                <p class="text-xs text-gray-500">{{ __('company_plan.manage_hint') }}</p>
                <button type="submit" class="tc-btn-primary">{{ __('company_plan.save') }}</button>
            </form>
        @elseif($vigente === 'gratis')
            <div class="w-full max-w-sm">
                @if($empresa->pro_solicitado_at)
                    <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">{{ __('company_plan.requested_on', ['date' => $empresa->pro_solicitado_at->format('d/m/Y')]) }}</p>
                @else
                    <form method="POST" action="{{ route('admin.empresa.plan.solicitud') }}">
                        @csrf
                        <button type="submit" class="tc-btn-primary">{{ __('company_plan.request_button') }}</button>
                    </form>
                    <p class="mt-2 text-xs text-gray-500">{{ __('company_plan.request_hint') }}</p>
                @endif
            </div>
        @endif
    </div>
</section>
