<x-mail::message>
{{ __('company_registration.mail.greeting', ['name' => $administrador->nombre]) }}

{{ __('company_registration.mail.approved_intro', ['company' => $empresa->nombre]) }}

<x-mail::button :url="route('login')">
{{ __('company_registration.mail.approved_button') }}
</x-mail::button>

{{ __('company_registration.mail.approved_portal', ['url' => route('portal.inicio', ['empresa' => $empresa->slug])]) }}

{{ __('company_registration.mail.signature') }}
</x-mail::message>
