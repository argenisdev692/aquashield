<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\SocialMedia\Application\Ports\SocialMediaAssetRendererPort;
use Modules\SocialMedia\Application\Ports\SocialMediaContentEvaluatorPort;
use Modules\SocialMedia\Application\Ports\SocialMediaContentGeneratorPort;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Application\Ports\SocialMediaGenerationDispatcherPort;
use Modules\SocialMedia\Application\Ports\SocialMediaIdeaRepositoryPort;
use Modules\SocialMedia\Application\Ports\SocialMediaTopicIdeatorPort;
use Modules\SocialMedia\Infrastructure\Ai\LaravelAiSocialMediaAssistantAdapter;
use Modules\SocialMedia\Infrastructure\Ai\LaravelAiSocialMediaEvaluatorAdapter;
use Modules\SocialMedia\Infrastructure\Ai\SocialMediaAssetRenderer;
use Modules\SocialMedia\Infrastructure\Console\Commands\PruneSocialMediaExportsCommand;
use Modules\SocialMedia\Infrastructure\Console\Commands\PublishScheduledSocialMediaContentCommand;
use Modules\SocialMedia\Infrastructure\Persistence\Repositories\EloquentSocialMediaContentRepository;
use Modules\SocialMedia\Infrastructure\Persistence\Repositories\EloquentSocialMediaIdeaRepository;
use Modules\SocialMedia\Infrastructure\Queue\QueuedSocialMediaGenerationDispatcher;

final class SocialMediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SocialMediaContentRepositoryPort::class, EloquentSocialMediaContentRepository::class);
        $this->app->bind(SocialMediaIdeaRepositoryPort::class, EloquentSocialMediaIdeaRepository::class);
        $this->app->bind(SocialMediaGenerationDispatcherPort::class, QueuedSocialMediaGenerationDispatcher::class);

        // Both TEXT ports resolve to the same adapter instance per request —
        // one Tavily research round-trip is shared if a caller ever needs
        // more than one during the same request (mirrors Post's adapter).
        $this->app->singleton(LaravelAiSocialMediaAssistantAdapter::class);
        $this->app->bind(SocialMediaTopicIdeatorPort::class, LaravelAiSocialMediaAssistantAdapter::class);
        $this->app->bind(SocialMediaContentGeneratorPort::class, LaravelAiSocialMediaAssistantAdapter::class);

        // Scoring and rendering are separate adapters on purpose: the judge
        // must run on a different model than the writer, and the renderer
        // must be callable once, after the loop, instead of per iteration.
        $this->app->bind(SocialMediaContentEvaluatorPort::class, LaravelAiSocialMediaEvaluatorAdapter::class);
        $this->app->bind(SocialMediaAssetRendererPort::class, SocialMediaAssetRenderer::class);
    }

    public function boot(): void
    {
        $this->configureRateLimiters();
        $this->loadRoutesFrom(__DIR__.'/../Infrastructure/Routes/web.php');
        Route::middleware('api')->prefix('api')->group(__DIR__.'/../Infrastructure/Routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands([
                PublishScheduledSocialMediaContentCommand::class,
                PruneSocialMediaExportsCommand::class,
            ]);
        }
    }

    /**
     * AI calls are real, billed provider requests. Minute limits stop a burst;
     * the daily limits stop a patient script from draining the budget.
     */
    private function configureRateLimiters(): void
    {
        RateLimiter::for('social-media-ai-topics', fn (Request $request): Limit => $this->perMinute($request, 10));
        RateLimiter::for('social-media-ai-generate', fn (Request $request): Limit => $this->perMinute($request, 5));
        RateLimiter::for('social-media-ai-status', fn (Request $request): Limit => $this->perMinute($request, 30));

        RateLimiter::for(
            'social-media-ai-topics-daily',
            fn (Request $request): Limit => $this->perDay(
                $request,
                (int) config('ai.social_media.daily_topic_requests', 40),
            ),
        );

        RateLimiter::for(
            'social-media-ai-generate-daily',
            fn (Request $request): Limit => $this->perDay(
                $request,
                (int) config('ai.social_media.daily_generations', 20),
            ),
        );
    }

    private function perMinute(Request $request, int $attempts): Limit
    {
        return Limit::perMinute($attempts)
            ->by($this->key($request))
            ->response(static fn (Request $request, array $headers) => response(
                ['message' => 'Too many AI requests. Please slow down.'],
                429,
                $headers,
            ));
    }

    private function perDay(Request $request, int $attempts): Limit
    {
        return Limit::perDay($attempts)
            ->by($this->key($request))
            ->response(static fn (Request $request, array $headers) => response(
                ['message' => 'The daily AI budget has been reached. Try again tomorrow.'],
                429,
                $headers,
            ));
    }

    private function key(Request $request): string
    {
        return (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
    }
}
