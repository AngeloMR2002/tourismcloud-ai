<x-mail::message>
{{ __('auth.reset_code_hint') }}

<x-mail::panel>
**{{ $codigo }}**
</x-mail::panel>

{{ __('auth.reset_email_body', ['code' => $codigo]) }}
</x-mail::message>
