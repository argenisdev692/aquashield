<?php

declare(strict_types=1);

namespace Modules\Blog\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class BlogServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for(
            'landing-public',
            static fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()),
        );

        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        Route::middleware('api')
            ->prefix('api')
            ->group(__DIR__.'/../Routes/api.php');
    }
}
