<?php

return [
    'project_id' => env('FIREBASE_PROJECT_ID'),

    'database_id' => env('FIRESTORE_DATABASE_ID', '(default)'),

    'credentials_path' => env('GOOGLE_APPLICATION_CREDENTIALS'),

    'collections' => [
        'solicitudes_ia' => 'solicitudes_ia',
    ],
];
