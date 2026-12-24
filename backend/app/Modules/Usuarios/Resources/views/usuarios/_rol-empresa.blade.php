{{-- Rol y empresa: la empresa solo se elige desde la cuenta de la plataforma; una empresa crea su propio personal. --}}
<div>
    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('admin_users.system_role') }} <span class="text-red-500">*</span></label>
    <select name="rol" required class="tc-select">
        @foreach($roles as $opcionRol)
            <option value="{{ $opcionRol }}" @selected($rolActual === $opcionRol)>{{ __('admin_users.roles.' . $opcionRol) }}</option>
        @endforeach
    </select>
    @error('rol') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
</div>

@if($empresas !== null)
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('admin_users.company') }}</label>
        <select name="organizacion_id" class="tc-select">
            <option value="">{{ __('admin_users.select_company') }}</option>
            @foreach($empresas as $empresa)
                <option value="{{ $empresa->id }}" @selected((string) $empresaActual === (string) $empresa->id)>{{ $empresa->nombre }}@if($empresa->estado !== 'activo') ({{ __('admin_users.statuses.inactivo') }})@endif</option>
            @endforeach
        </select>
        <p class="text-xs text-gray-500 mt-1">{{ __('admin_users.company_hint') }}</p>
        @error('organizacion_id') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
    </div>
@endif
