<?php

return [
    'project_id' => env('FIREBASE_PROJECT_ID'),

    'database_id' => env('FIRESTORE_DATABASE_ID', '(default)'),

    'credentials_path' => env('GOOGLE_APPLICATION_CREDENTIALS'),

    // Configuración de la federación de identidades (JSON de tipo external_account, sin secretos) como texto:
    // ai-service en AWS la recibe por variable, sin archivos en la imagen. Tiene prioridad sobre credentials_path.
    'credentials_json' => env('GOOGLE_CREDENCIALES_FEDERACION'),

    // host:puerto del emulador de Firestore (p. ej. firestore:8080). Si se define, no se usan
    // credenciales de Google. No se permite en producción.
    'emulator_host' => env('FIRESTORE_EMULATOR_HOST'),

    'collections' => [
        'solicitudes_ia' => 'solicitudes_ia',
    ],
];
