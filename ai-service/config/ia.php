<?php

return [
    'proveedor' => env('LLM_PROVEEDOR', 'gemini'),
    'respaldo' => env('LLM_RESPALDO', 'openai'),

    'gemini' => [
        'clave' => env('GEMINI_API_KEY'),
        'modelo' => env('GEMINI_MODEL'),
        'modelos_autorizados' => env('GEMINI_MODELOS_AUTORIZADOS'),
    ],
    'openai' => [
        'clave' => env('OPENAI_API_KEY'),
        'modelo' => env('OPENAI_MODEL'),
        'modelos_autorizados' => env('OPENAI_MODELOS_AUTORIZADOS'),
    ],
];
