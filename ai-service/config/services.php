<?php

return [
    /*
    | Resiliencia de las llamadas entre servicios (ver LlamadaServicio): intentos por consulta,
    | espera base entre reintentos y circuit breaker (fallos seguidos para abrirlo y su duración).
    */
    'resiliencia' => [
        'intentos' => (int) env('SERVICIOS_INTENTOS', 3),
        'espera_base_ms' => (int) env('SERVICIOS_ESPERA_BASE_MS', 100),
        'umbral' => (int) env('SERVICIOS_CIRCUITO_UMBRAL', 5),
        'apertura_segundos' => (int) env('SERVICIOS_CIRCUITO_SEGUNDOS', 30),
    ],

    /*
    | Hosts de la red privada (Docker/Kubernetes) a los que se permite llamar por HTTP.
    | Lista separada por comas; vacía por defecto. Ver App\Modules\GeneracionItinerarios\Services\OrigenServicio.
    */
    'http_internos' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('SERVICIOS_HTTP_INTERNOS', '')),
    ))),

    'contexto_turistico' => [
        'catalogo_url' => env('CONTEXTO_CATALOGO_URL'),
        // Secreto compartido con el gateway (GATEWAY_CLAVE_SERVICIO): cuando ai consulta el catálogo por el gateway
        // público (ai en AWS), el gateway no le aplica el límite por IP. Solo se envía por HTTPS.
        'clave_gateway' => env('CONTEXTO_CATALOGO_CLAVE_GATEWAY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
