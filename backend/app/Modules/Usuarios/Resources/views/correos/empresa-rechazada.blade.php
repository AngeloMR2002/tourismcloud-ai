<x-mail::message>
{{ __('company_registration.mail.greeting', ['name' => $administrador->nombre]) }}

{{ __('company_registration.mail.rejected_intro', ['company' => $empresa->nombre]) }}

<x-mail::panel>
{{ $empresa->motivo_rechazo }}
</x-mail::panel>

{{ __('company_registration.mail.rejected_retry') }}

{{ __('company_registration.mail.signature') }}
</x-mail::message>
