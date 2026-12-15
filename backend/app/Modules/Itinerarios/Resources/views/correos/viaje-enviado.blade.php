<x-mail::message>
{{ __('trips.mail.greeting', ['name' => $destinatario->nombre]) }}

{{ __('trips.mail.sent_intro', ['tourist' => $turista, 'plan' => $plan, 'destination' => $destino]) }}

<x-mail::panel>
{{ __('trips.mail.sent_dates', ['start' => $inicio, 'end' => $fin]) }}
</x-mail::panel>

<x-mail::button :url="$enlace">
{{ __('trips.mail.sent_button') }}
</x-mail::button>

{{ __('trips.mail.signature') }}
</x-mail::message>
