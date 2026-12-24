<x-mail::message>
{{ __('company_registration.mail.reset_button_hint') }}

<x-mail::panel>
**{{ $codigo }}**
</x-mail::panel>

{{ __('auth.reset_email_body', ['code' => $codigo]) }}
</x-mail::message>
