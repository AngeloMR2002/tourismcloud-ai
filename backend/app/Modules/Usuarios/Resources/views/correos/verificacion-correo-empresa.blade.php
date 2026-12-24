<x-mail::message>
{{ __('company_registration.mail.greeting', ['name' => $administrador->nombre]) }}

{{ __('company_registration.mail.verify_intro', ['company' => $empresa->nombre]) }}

<x-mail::button :url="$enlace">
{{ __('company_registration.mail.verify_button') }}
</x-mail::button>

{{ __('company_registration.mail.verify_expiry') }}

{{ __('company_registration.mail.signature') }}
</x-mail::message>
