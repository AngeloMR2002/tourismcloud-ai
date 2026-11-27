<?php

return [
    'project_id' => env('FIREBASE_PROJECT_ID'),

    'database_id' => env('FIRESTORE_DATABASE_ID', '(default)'),

    'credentials_path' => env('GOOGLE_APPLICATION_CREDENTIALS'),

    // host:puerto del emulador de Firestore (p. ej. firestore:8080). Si se define, no se usan
    // credenciales de Google. No se permite en producción.
    'emulator_host' => env('FIRESTORE_EMULATOR_HOST'),

    'collections' => [
        'solicitudes_ia' => 'solicitudes_ia',
    ],
];
