<?php

return [
    // Origen del servicio, sin /api, query string ni credenciales.
    'url' => env('CATALOGO_URL'),
    // Origen con el que el navegador ve las imágenes del catálogo (p. ej. el gateway). Si no se
    // define, coincide con CATALOGO_URL, como cuando cada servicio se ejecuta en su propio puerto.
    'url_publica' => env('CATALOGO_URL_PUBLICA') ?: env('CATALOGO_URL'),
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
        // IDENTIDAD_FIRMADA_SECRET se conserva como nombre anterior de la variable.
        'secreto' => env('CATALOGO_IDENTIDAD_FIRMADA_SECRET') ?: env('IDENTIDAD_FIRMADA_SECRET'),
    ],
];
