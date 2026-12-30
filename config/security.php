<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Response Headers
    |--------------------------------------------------------------------------
    |
    | Consumed by Shared\Infrastructure\Http\Middleware\SecurityHeaders.
    | All keys have code defaults in the middleware — this file makes the
    | policy explicit and reviewable instead of implicit.
    |
    */

    'headers' => [
        'permissions_policy' => env('PERMISSIONS_POLICY', 'camera=(), microphone=(), geolocation=()'),

        'hsts' => [
            'enabled' => env('HSTS_ENABLED', true),
            'max_age' => env('HSTS_MAX_AGE', 31536000),
            'include_subdomains' => env('HSTS_SUBDOMAINS', true),
            'preload' => env('HSTS_PRELOAD', false),
        ],

        'csp' => [
            // Extra sources appended to the nonce-strict script-src.
            'script_src' => [],
            // Pusher/Reverb, CDNs: same-origin is default, extend here.
            'connect_src' => [],
            // `data:` covers images built in the browser: the two-factor QR code
            // (`useTwoFactorSettings`) and signature pads (`SignatureField`).
            // `blob:` is the preview of a file the user just chose
            // (`URL.createObjectURL` in `useFilePreviews`: portfolio, post and
            // avatar uploads). Only a script of this origin can mint one and it
            // never names a remote host, so it opens no external image source.
            'img_src' => ['data:', 'blob:'],
            'font_src' => [],
        ],
    ],

];
