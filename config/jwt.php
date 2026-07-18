<?php

return [
    /*
    |--------------------------------------------------------------------------
    | JWT Access Token Secret
    |--------------------------------------------------------------------------
    | Signs access tokens. Must differ from jwt.refresh_secret.
    | In production: injected via ECS secrets from SSM /media-api/{env}/jwt/secret
    */
    'secret' => env('JWT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | JWT Refresh Token Secret
    |--------------------------------------------------------------------------
    | Signs refresh tokens. Must be a separate value from jwt.secret.
    | JwtTokenAdapter constructor throws \RuntimeException at startup if this is
    | empty or equals jwt.secret, causing the ECS task to fail before serving traffic.
    | In production: injected via ECS secrets from SSM /media-api/{env}/jwt/refresh-secret
    */
    'refresh_secret' => env('JWT_REFRESH_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Access Token TTL (minutes)
    |--------------------------------------------------------------------------
    */
    'ttl' => (int) env('JWT_TTL', 15),

    /*
    |--------------------------------------------------------------------------
    | Refresh Token TTL (minutes)
    |--------------------------------------------------------------------------
    | Default: 10080 = 7 days
    */
    'refresh_ttl' => (int) env('JWT_REFRESH_TTL', 10080),

    /*
    |--------------------------------------------------------------------------
    | Algorithm
    |--------------------------------------------------------------------------
    | HS256 is the only supported algorithm. Do not change.
    */
    'algo' => 'HS256',
];
