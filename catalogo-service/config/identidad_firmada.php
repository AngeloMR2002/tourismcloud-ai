<?php

return [
    'version' => 1,
    'emisor' => 'tourismcloud-monolito',
    'audiencia' => 'tourismcloud-catalogo',
    'algoritmo' => 'HS256',
    'vigencia_maxima' => 30,
    'tolerancia_reloj' => 5,
    'tipo' => 'tourismcloud-admin+jwt',
    'identificador_clave' => 'catalogo-v1',
    // IDENTIDAD_FIRMADA_SECRET se conserva como nombre anterior de la variable.
    'secreto' => env('CATALOGO_IDENTIDAD_FIRMADA_SECRET') ?: env('IDENTIDAD_FIRMADA_SECRET'),
];
