<?php

declare(strict_types=1);

/*
| ContactSupport configuration.
|
| The public form is unauthenticated, so the per-IP throttle is the first line
| of defence and the honeypot challenge is the second. Keep both conservative:
| a genuine visitor rarely sends more than one message per minute, but may
| reload the form and fetch a fresh challenge several times.
|
| `enabled` is the operational kill switch and defaults to false (fail
| closed): an unconfigured deployment returns 404 on both routes instead of
| collecting messages nobody expects. The staff inbox is not affected. Each
| stored message e-mails the Company Data address through the `emails` queue.
| `.env.example` turns it on for local development.
*/

return [
    'enabled' => (bool) env('CONTACT_SUPPORT_ENABLED', false),

    /*
    | Server-authoritative consent text version. The client never chooses this:
    | it is the disclosure this deployment actually published.
    */
    'sms_consent_version' => env('CONTACT_SUPPORT_SMS_CONSENT_VERSION', 'contact-sms-v1-2026-12-02'),

    'public' => [
        'throttle_per_minute' => (int) env('CONTACT_SUPPORT_THROTTLE_PER_MINUTE', 5),
        'throttle_per_day' => (int) env('CONTACT_SUPPORT_THROTTLE_PER_DAY', 100),
        'honeypot_throttle_per_minute' => (int) env('CONTACT_SUPPORT_HONEYPOT_THROTTLE_PER_MINUTE', 30),
    ],
];
