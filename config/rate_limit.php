<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Maximum Number of Attempts
    |--------------------------------------------------------------------------
    |
    | Default maximum attempts per request rate limit window.
    |
    */
    'max_attempts' => env('RATE_LIMIT_MAX_ATTEMPTS', 60),

    /*
    |--------------------------------------------------------------------------
    | Rate Limit Window Seconds
    |--------------------------------------------------------------------------
    |
    | Duration of the rate limit window in seconds.
    |
    */
    'window_seconds' => env('RATE_LIMIT_WINDOW_SECONDS', 60),
];
