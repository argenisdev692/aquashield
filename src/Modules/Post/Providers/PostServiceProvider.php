<?php

declare(strict_types=1);

namespace Modules\Post\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;
use Modules\Post\Application\Ports\PostContentEvaluatorPort;
use Modules\Post\Application\Ports\PostContentGeneratorPort;
use Modules\Post\Application\Ports\PostCoverImageManagerPort;
use Modules\Post\Application\Ports\PostCoverImageRendererPort;
use Modules\Post\Application\Ports\PostGenerationDispatcherPort;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Application\Ports\PostTopicIdeatorPort;
use Modules\Post\Domain\Ports\PostAiFailureLoggerPort;
use Modules\Post\Domain\Ports\PostGenerationProgressPort;
use Modules\Post\Domain\Ports\PostHtmlSanitizerPort;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;
use Modules\Post\Infrastructure\Ai\DomPostContentSanitizer;
use Modules\Post\Infrastructure\Ai\LaravelAiPostAssistantAdapter;
use Modules\Post\Infrastructure\Ai\LaravelAiPostEvaluatorAdapter;
use Modules\Post\Infrastructure\Ai\LogPostAiFailure;
use Modules\Post\Infrastructure\Ai\PostCoverImageManager;
use Modules\Post\Infrastructure\Ai\PostCoverImageRenderer;
use Modules\Post\Infrastructure\Cache\PostPublicFeedCache;
use Modules\Post\Infrastructure\Console\Commands\PrunePostAiGenerationsCommand;
use Modules\Post\Infrastructure\Console\Commands\PublishScheduledPostsCommand;
use Modules\Post\Infrastructure\Persistence\Eloquent\PostGenerationProgressReporter;
use Modules\Post\Infrastructure\Persistence\Repositories\EloquentPostAiGenerationRepository;
use Modules\Post\Infrastructure\Persistence\Repositories\EloquentPostRepository;
use Modules\Post\Infrastructure\Queue\QueuedPostGenerationDispatcher;

final class PostServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PostRepositoryPort::class, EloquentPostRepository::class);
        $this->app->bind(PostAiGenerationRepositoryPort::class, EloquentPostAiGenerationRepository::class);
        $this->app->bind(PostPublicFeedCachePort::class, PostPublicFeedCache::class);
        $this->app->bind(PostGenerationDispatcherPort::class, QueuedPostGenerationDispatcher::class);

        $this->app->bind(PostTopicIdeatorPort::class, LaravelAiPostAssistantAdapter::class);
        $this->app->bind(PostContentGeneratorPort::class, LaravelAiPostAssistantAdapter::class);
        $this->app->bind(PostContentEvaluatorPort::class, LaravelAiPostEvaluatorAdapter::class);
        $this->app->bind(PostCoverImageRendererPort::class, PostCoverImageRenderer::class);
        $this->app->bind(PostCoverImageManagerPort::class, PostCoverImageManager::class);
        $this->app->bind(PostHtmlSanitizerPort::class, DomPostContentSanitizer::class);
        $this->app->bind(PostGenerationProgressPort::class, PostGenerationProgressReporter::class);
        $this->app->bind(PostAiFailureLoggerPort::class, LogPostAiFailure::class);
    }

    public function boot(): void
    {
        $this->configureRateLimiters();
        $this->loadMigrationsFrom(__DIR__.'/../Infrastructure/Persistence/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
        Route::middleware('api')->prefix('api')->group(__DIR__.'/../Routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands([
                PrunePostAiGenerationsCommand::class,
                PublishScheduledPostsCommand::class,
            ]);
        }
    }

    private function configureRateLimiters(): void
    {
        RateLimiter::for('post-ai-generate', fn (Request $request): Limit => $this->perUser($request, 5));
        RateLimiter::for('post-ai-assist', fn (Request $request): Limit => $this->perUser($request, 10));
        RateLimiter::for('post-ai-status', fn (Request $request): Limit => $this->perUser($request, 30));
        RateLimiter::for(
            'post-ai-generate-daily',
            fn (Request $request): Limit => $this->perDay($request, (int) config('ai.post.daily_generations', 20)),
        );
        RateLimiter::for(
            'post-ai-topics-daily',
            fn (Request $request): Limit => $this->perDay($request, (int) config('ai.post.daily_topic_requests', 40)),
        );
    }

    private function perUser(Request $request, int $attempts): Limit
    {
        return Limit::perMinute($attempts)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(static fn (Request $request, array $headers) => response(
                ['message' => 'Too many AI requests. Please slow down.'],
                429,
                $headers,
            ));
    }

    private function perDay(Request $request, int $attempts): Limit
    {
        return Limit::perDay($attempts)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response(static fn (Request $request, array $headers) => response(
                ['message' => 'The daily AI assistance budget has been reached. Try again tomorrow.'],
                429,
                $headers,
            ));
    }
}
