<?php

return [
    'version' => 1,
    'emisor' => 'tourismcloud-monolito',
    'audiencia' => 'tourismcloud-itinerary',
    'algoritmo' => 'HS256',
    'vigencia_maxima' => 30,
    'tolerancia_reloj' => 5,
    'tipo' => 'tourismcloud-admin+jwt',
    'identificador_clave' => 'itinerary-v1',
    'secreto' => env('ITINERARY_IDENTIDAD_FIRMADA_SECRET'),
];
