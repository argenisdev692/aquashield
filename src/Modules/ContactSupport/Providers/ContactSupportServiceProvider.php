<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ContactSupportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for(
            'contact-supports',
            static fn (Request $request): array => [
                Limit::perMinute((int) config('contact-support.public.throttle_per_minute', 5))
                    ->by((string) $request->ip()),
                Limit::perDay((int) config('contact-support.public.throttle_per_day', 100))
                    ->by((string) $request->ip()),
            ],
        );

        RateLimiter::for(
            'contact-supports-honeypot',
            static fn (Request $request): Limit => Limit::perMinute(
                (int) config('contact-support.public.honeypot_throttle_per_minute', 30),
            )->by((string) $request->ip()),
        );

        $this->loadRoutesFrom(__DIR__.'/../Routes/api.php');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
    }
}
