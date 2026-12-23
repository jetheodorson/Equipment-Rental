<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Transitional Authentication Bridge
    |--------------------------------------------------------------------------
    |
    | Allow Laravel-authenticated requests to access approved Express
    | resources during the incremental backend migration.
    |
    | The bridge remains disabled unless explicitly enabled.
    |
    */

    'enabled' => env('AUTH_BRIDGE_ENABLED', false) === true,

    /*
    |--------------------------------------------------------------------------
    | Internal Express Service URL
    |--------------------------------------------------------------------------
    |
    | Docker Compose supplies the internal Express service address.
    | The destination must be validated before forwarding requests.
    |
    */

    'url' => env('AUTH_BRIDGE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Shared Authentication Secret
    |--------------------------------------------------------------------------
    |
    | Dedicated server-to-server credential shared exclusively between
    | Laravel and Express. Never expose this value to the frontend.
    |
    */

    'secret' => env('AUTH_BRIDGE_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Request Timeouts
    |--------------------------------------------------------------------------
    |
    | Bound connection and request durations to prevent unavailable
    | Express resources from indefinitely blocking Laravel requests.
    |
    */

    'connect_timeout' => 3,

    'timeout' => 10,

];
