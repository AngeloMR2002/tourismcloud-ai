<?php

return [
    // Origen del servicio, sin /api, query string ni credenciales.
    'url' => env('CATALOGO_URL'),
    'timeout' => 10,
    'connect_timeout' => 3,

    'identidad' => [
        'version' => 1,
        'emisor' => 'tourismcloud-monolito',
        'audiencia' => 'tourismcloud-catalogo',
        'algoritmo' => 'HS256',
        'tipo' => 'tourismcloud-admin+jwt',
        'identificador_clave' => 'catalogo-v1',
        'vigencia' => 30,
        'secreto' => env('IDENTIDAD_FIRMADA_SECRET'),
    ],
];
