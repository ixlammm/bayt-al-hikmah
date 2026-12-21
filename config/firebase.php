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

    /*
    |--------------------------------------------------------------------------
    | Server-to-server requests
    |--------------------------------------------------------------------------
    |
    | The SvelteKit server authenticates to this API on behalf of a signed-in
    | seller with this shared secret plus the verified uid headers. Keeping it
    | empty disables this path and only allows Firebase ID token bearer auth.
    |
    */

    'internal_secret' => env('INTERNAL_API_SECRET', ''),

];
