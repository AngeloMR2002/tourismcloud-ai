<x-mail::message>
{{ __('trips.mail.greeting', ['name' => $turista->nombre]) }}

{{ __('trips.mail.cancelled_intro', ['company' => $empresa, 'plan' => $plan]) }}

<x-mail::panel>
{{ $motivo }}
</x-mail::panel>

<x-mail::button :url="$enlace">
{{ __('trips.mail.cancelled_button') }}
</x-mail::button>

{{ __('trips.mail.signature') }}
</x-mail::message>
