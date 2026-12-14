<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Top-N per category limits by surface
    |--------------------------------------------------------------------------
    |
    | Call sites pass these into TagCategoryStatsService; tests should pass an
    | explicit limit instead of asserting these defaults.
    |
    */

    'per_category' => [
        'user' => 5,
        'series' => 5,
        'dashboard' => 5,
        'filament' => 15,
    ],

    'cache_ttl_seconds' => 600,

];
