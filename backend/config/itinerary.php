<?php

return [
    'preferencias_remotas' => env('ITINERARY_PREFERENCIAS_REMOTAS', false),
    'itinerarios_remotos' => env('ITINERARY_ITINERARIOS_REMOTOS', false),
    'url' => env('ITINERARY_URL'),
    'secreto' => env('ITINERARY_IDENTIDAD_FIRMADA_SECRET'),
];
