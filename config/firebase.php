<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Firebase project
    |--------------------------------------------------------------------------
    |
    | The storefront signs sellers in with Firebase Authentication. Requests
    | to the store API carry a Firebase ID token, verified against this
    | project's public certificates.
    |
    */

    'project_id' => env('FIREBASE_PROJECT_ID', 'ta3alam-dz'),

    'certificates_url' => env(
        'FIREBASE_CERTIFICATES_URL',
        'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com'
    ),

    'certificates_ttl' => (int) env('FIREBASE_CERTIFICATES_TTL', 3600),

];
