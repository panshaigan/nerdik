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
    | Profanity / blocked terms
    |--------------------------------------------------------------------------
    |
    | Words live in the `discussion_blocked_terms` table (Filament: Blocked words).
    | Matching is whole-word and case-insensitive; hits are masked on display
    | (c******d). “WTF” is never masked.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Posts loaded per page
    |--------------------------------------------------------------------------
    */

    'posts_page_size' => 25,
];
