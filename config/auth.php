<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Client Credentials
    |--------------------------------------------------------------------------
    | M2M client identity. APP_CLIENT_SECRET must be a bcrypt hash of the
    | actual secret value (generated with: php -r "echo password_hash('secret', PASSWORD_BCRYPT);").
    | In production: both values injected via ECS secrets from SSM.
    */
    'client_id'     => env('APP_CLIENT_ID'),
    'client_secret' => env('APP_CLIENT_SECRET'),
];
