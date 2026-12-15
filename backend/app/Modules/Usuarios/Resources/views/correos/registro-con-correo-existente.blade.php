<x-mail::message>
{{ __('company_registration.mail.existing_intro') }}

{{ __('company_registration.mail.existing_action') }}

<x-mail::button :url="route('login')">
{{ __('company_registration.mail.existing_button') }}
</x-mail::button>

{{ route('password.request') }}

{{ __('company_registration.mail.signature') }}
</x-mail::message>
