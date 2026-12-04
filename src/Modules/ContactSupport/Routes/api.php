<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ContactSupport\Http\Controllers\Api\ContactSupportController;
use Modules\ContactSupport\Http\Middleware\EnsureContactSupportEnabled;

/*
| Public contact intake. Stateless (`api` middleware) and documented by
| Scramble under /api. No auth by design; the `contact-supports` limiter is
| registered by the module provider. A form must fetch the honeypot challenge
| before POSTing; missing fields get 422, while a filled trap is silently
| accepted without writing a row. A disabled intake answers 404.
*/
Route::middleware(['api', 'throttle:contact-supports', EnsureContactSupportEnabled::class])
    ->prefix('api')
    ->group(function (): void {
        Route::post('/contact-supports', [ContactSupportController::class, 'store'])
            ->name('api.contact-supports.store');
    });

Route::middleware(['api', 'throttle:contact-supports-honeypot', EnsureContactSupportEnabled::class])
    ->prefix('api')
    ->group(function (): void {
        Route::get('/contact-supports/honeypot', [ContactSupportController::class, 'honeypot'])
            ->name('api.contact-supports.honeypot');
    });
