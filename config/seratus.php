<?php

return [
    'analytics' => [
        'enabled' => filter_var(env('SERATUS_ANALYTICS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'measurement_id' => env('SERATUS_ANALYTICS_MEASUREMENT_ID'),
    ],
    // Opt in only after the old scheduler is fenced. Staging never opts in.
    'integrations_enabled' => (bool) env('SERATUS_INTEGRATIONS_ENABLED', false),
    'mailbox' => [
        'host' => env('SERATUS_IMAP_HOST', 'imap.gmail.com'),
        'port' => (int) env('SERATUS_IMAP_PORT', 993),
        'encryption' => 'ssl',
        'validate_cert' => true,
        'username' => env('SERATUS_IMAP_USERNAME'),
        'password' => env('SERATUS_IMAP_PASSWORD'),
        'protocol' => 'imap',
        'timeout' => 30,
        'authentication' => null,
    ],
];
