<?php

return [
    'ip' => [
        'creates_per_minute' => env('LIMIT_IP_PER_MINUTE', 10),
        'creates_per_day' => env('LIMIT_IP_PER_DAY', 200),
    ],
    'guest' => [
        'max_links_per_day' => env('LIMIT_GUEST_PER_DAY', 50),
        'max_total_links' => env('LIMIT_GUEST_TOTAL', 200),
    ],
    'user' => [
        'max_links_per_day' => env('LIMIT_USER_PER_DAY', 200),
        'max_active_links' => env('LIMIT_USER_ACTIVE', 1000),
        // What an account can keep besides links. Someone already over a cap keeps everything and only cannot add more.
        'max_folders' => (int) env('LIMIT_USER_FOLDERS', 200),
        'max_tags' => (int) env('LIMIT_USER_TAGS', 500),
        // Notes on one link.
        'max_comments' => (int) env('LIMIT_LINK_COMMENTS', 200),
    ],
    // One request of a CSV import works this long, then the page offers to go on: below the 60 seconds a web server waits.
    'import_seconds' => (int) env('LIMIT_IMPORT_SECONDS', 40),
];
