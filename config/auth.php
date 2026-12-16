<?php

declare(strict_types=1);

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | Brute-force and idle-session policy
    |--------------------------------------------------------------------------
    |
    | The route limiter (5/min) bounds a burst; these values bound the account
    | and the session. Lockout is durable in the users table, so it survives a
    | cache flush and applies to the web and API transports alike.
    |
    | `idle.warn_after_minutes` is the product's 3-or-5 minute choice: set
    | AUTH_IDLE_WARN_MINUTES=3 for the stricter window, 5 for the default.
    | `server_buffer_seconds` is only clock/network skew tolerance; the browser
    | still counts down exactly `grace_seconds`.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Staff e-mail domain policy
    |--------------------------------------------------------------------------
    |
    | Empty values fall back to the defaults in App\Rules\AllowedEmailDomain,
    | which include the company domain and the consumer providers the product
    | intentionally accepts. Override the lists in a deployment without editing
    | code; set AUTH_ALLOWED_EMAIL_DOMAINS to a comma-separated list.
    |
    */

    'email_domains' => [
        'allowed' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AUTH_ALLOWED_EMAIL_DOMAINS', '')),
        ))),
        'blocked' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AUTH_BLOCKED_EMAIL_DOMAINS', '')),
        ))),
    ],

    'hardening' => [
        'lockout' => [
            'max_attempts' => (int) env('AUTH_MAX_FAILED_ATTEMPTS', 5),
            'duration_minutes' => (int) env('AUTH_LOCKOUT_MINUTES', 60),
        ],

        'idle' => [
            'warn_after_minutes' => (int) env('AUTH_IDLE_WARN_MINUTES', 5),
            'grace_seconds' => (int) env('AUTH_IDLE_GRACE_SECONDS', 60),
            'server_buffer_seconds' => 15,
        ],
        'api' => [
            // Absolute life of a token session, counted from the password
            // sign-in; refreshing never extends it.
            'max_session_days' => (int) env('AUTH_API_MAX_SESSION_DAYS', 7),
        ],
    ],

];
