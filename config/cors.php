<?php

declare(strict_types=1);

/*
| Cross-origin access to the API. Without this file the framework default
| applies, which allows every origin.
|
| CORS_ALLOWED_ORIGINS (comma separated) replaces the company website list, for
| example to add a local landing page during development. APP_URL is always
| allowed. A wildcard is dropped on purpose.
*/

$origins = [
    ...explode(',', (string) env(
        'CORS_ALLOWED_ORIGINS',
        'https://aquashieldrestorationusa.com,https://www.aquashieldrestorationusa.com',
    )),
    (string) env('APP_URL', 'http://localhost'),
];

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_filter(
        array_map(static fn (string $origin): string => rtrim(trim($origin), '/'), $origins),
        static fn (string $origin): bool => $origin !== '' && $origin !== '*',
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,
];
