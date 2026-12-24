<?php

return [
    'version' => 1,
    'emisor' => 'tourismcloud-monolito',
    'audiencia' => 'tourismcloud-ai',
    'algoritmo' => 'HS256',
    'vigencia_maxima' => 30,
    'tolerancia_reloj' => 5,
    'tipo' => 'tourismcloud-admin+jwt',
    'identificador_clave' => 'ai-v1',
    'secreto' => env('AI_IDENTIDAD_FIRMADA_SECRET'),
];
