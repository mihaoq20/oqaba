<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CORS Configuration
    |--------------------------------------------------------------------------
    |
    | Controls cross-origin resource sharing for the v1 API.
    | In development, allow all origins for local SPA testing.
    | In production, restrict to the known frontend origin.
    |
    | The SPA frontend (React/Vue) and any mobile API consumers call the
    | /api/* routes with custom headers (Authorization, X-Requested-With).
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    // In dev, allow all origins. In production, set to the actual frontend URL.
    'allowed_origins' => [
        env('CORS_ALLOWED_ORIGIN', '*'),
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'X-CSRF-TOKEN'],

    'exposed_headers' => ['X-Total-Count', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'],

    // Allow the SPA to send credentials (cookies, Authorization header).
    'supports_credentials' => false,

    // How long (seconds) the browser should cache the preflight OPTIONS response.
    'max_age' => 86400,

];