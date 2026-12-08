<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Post rate limit
    |--------------------------------------------------------------------------
    |
    | Maximum discussion posts (create/edit) per user per minute.
    |
    */

    'posts_per_minute' => (int) env('DISCUSSION_POSTS_PER_MINUTE', 5),

    /*
    |--------------------------------------------------------------------------
    | Short burst limit (create/edit)
    |--------------------------------------------------------------------------
    |
    | Maximum posts allowed within the burst window before the per-minute cap.
    |
    */

    'posts_burst' => (int) env('DISCUSSION_POSTS_BURST', 2),

    'posts_burst_seconds' => (int) env('DISCUSSION_POSTS_BURST_SECONDS', 30),

    /*
    |--------------------------------------------------------------------------
    | Profanity / blocked terms (automoderation)
    |--------------------------------------------------------------------------
    |
    | Case-insensitive substring match against plain text after HTML is stripped.
    | Tests should override via Config::set in fixtures.
    |
    */

    'blocked_terms' => [
        // Placeholder — extend in production or locale-specific config.
    ],

    /*
    |--------------------------------------------------------------------------
    | Posts loaded per page
    |--------------------------------------------------------------------------
    */

    'posts_page_size' => 25,
];
