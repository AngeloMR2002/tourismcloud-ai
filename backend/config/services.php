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
    | Lista separada por comas; vacía por defecto. Ver App\Services\OrigenServicio.
    */
    'http_internos' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('SERVICIOS_HTTP_INTERNOS', '')),
    ))),

    'ai' => [
        'url' => env('AI_SERVICE_URL'),
        'secreto' => env('AI_IDENTIDAD_FIRMADA_SECRET'),
        // Generaciones de itinerario con IA permitidas por turista (ver LimiteGeneracionIA).
        'generaciones_por_minuto' => (int) env('IA_GENERACIONES_POR_MINUTO', 3),
        'generaciones_por_hora' => (int) env('IA_GENERACIONES_POR_HORA', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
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

    // Suscripción del plan Pro. Sin token, la página de la empresa indica que el pago no está disponible.
    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        'url' => env('MERCADOPAGO_URL', 'https://api.mercadopago.com'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        // Vacía o sin definir: se arma con APP_URL.
        'redirect' => env('GOOGLE_REDIRECT_URI') ?: rtrim((string) env('APP_URL', 'http://127.0.0.1:8000'), '/').'/auth/google/callback',
    ],

];
