<x-mail::message>
{{ __('company_registration.mail.review_intro', [
    'admin' => $administrador->nombre.' '.$administrador->apellido,
    'email' => $administrador->email,
    'company' => $empresa->nombre,
    'type' => __('platform_companies.types.'.$empresa->tipo),
]) }}

<x-mail::button :url="route('plataforma.empresas.index', ['estado' => 'pendiente'])">
{{ __('company_registration.mail.review_button') }}
</x-mail::button>
</x-mail::message>
