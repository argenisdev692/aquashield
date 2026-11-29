<?php

declare(strict_types=1);

namespace App\Providers;

use App\Listeners\AuthEventSubscriber;
use App\Listeners\GuardDestructiveCommandsOnRemoteDatabase;
use App\Models\User;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Response as ScrambleResponse;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\QueueBusy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Resend\Client as ResendClient;
use Resend\Contracts\Client as ResendClientContract;
use Resend\Laravel\Exceptions\ApiKeyIsMissing;
use Resend\Transporters\HttpTransporter;
use Resend\ValueObjects\ApiKey;
use Resend\ValueObjects\Transporter\BaseUri;
use Resend\ValueObjects\Transporter\Headers;
use Shared\Domain\Enums\Role;
use Shared\Infrastructure\Mail\CircuitBreakerTransport;
use Shared\Infrastructure\Resilience\CircuitBreaker\CircuitBreakerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        /*
         * The Resend SDK's default client is `new GuzzleClient()` with no
         * timeout, which means an unbounded HTTP call. Rebind the singleton
         * with explicit connect/total timeouts; the mail transport below wraps
         * it in the circuit breaker.
         */
        $this->app->singleton(ResendClientContract::class, static function (): ResendClientContract {
            $apiKey = config('resend.api_key') ?? config('services.resend.key');

            if (! is_string($apiKey) || $apiKey === '') {
                throw ApiKeyIsMissing::create();
            }

            return new ResendClient(new HttpTransporter(
                new GuzzleClient([
                    'timeout' => 10,
                    'connect_timeout' => 5,
                ]),
                BaseUri::from((string) (getenv('RESEND_BASE_URL') ?: 'api.resend.com')),
                Headers::withAuthorization(ApiKey::from($apiKey)),
            ));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * ONE outbound mail path: the `resend` mailer is backed by the native
         * Laravel Resend transport, the SDK's timed client above, and the
         * circuit breaker. Notifications, Mailables and MailInterface all use
         * this transport, so the protection cannot be forgotten per caller.
         */
        Mail::extend('resend', static fn (array $config = []): TransportInterface => new CircuitBreakerTransport(
            new ResendTransport(app(ResendClientContract::class)),
            app(CircuitBreakerInterface::class),
        ));

        // N+1 is a crash in dev, a logged warning in prod (backend skill §4).
        // `shouldBeStrict(false)` disables lazy-loading prevention, and Laravel
        // only invokes the violation callback while prevention is enabled. Keep
        // prevention on and let the callback replace the throw in production.
        Model::shouldBeStrict(! $this->app->isProduction());
        Model::preventLazyLoading();

        if ($this->app->isProduction()) {
            Model::handleLazyLoadingViolationUsing(function ($model, $relation): void {
                logger()->warning('Lazy loading ['.$relation.'] on ['.get_class($model).']');
            });

            // Belt-and-braces for Railway: even if a request reaches PHP
            // without X-Forwarded-Proto (queue worker, health probe, a proxy
            // change), every generated URL stays on HTTPS. Mixed content is
            // therefore impossible, and CSP `'self'` keeps matching @vite,
            // font preloads and redirects.
            URL::forceScheme('https');
        }

        // Auth audit + queued security email, one subscription for framework
        // and Fortify events. The subscriber is the only place that knows the
        // event-to-activity mapping.
        Event::subscribe(AuthEventSubscriber::class);

        // Scramble's RestrictedDocsAccess allows local or a `viewApiDocs`
        // gate. Production docs are therefore closed unless a super admin is
        // signed in; define the gate so the operator retains a controlled path.
        Gate::define('viewApiDocs', static fn (User $user): bool => $user->hasRole(Role::SuperAdmin->value));

        Scramble::afterOpenApiGenerated(static function (OpenApi $openApi): void {
            foreach ($openApi->paths as $path) {
                if (! str_ends_with($path->path, 'blog-categories/export/{format}')) {
                    continue;
                }

                $operation = $path->operations['get'] ?? null;

                if ($operation === null) {
                    continue;
                }

                $operation->responses = array_map(static function (mixed $response): mixed {
                    if ($response instanceof ScrambleResponse && (int) $response->code === 200) {
                        unset($response->content['application/json']);
                    }

                    return $response;
                }, $operation->responses ?? []);
            }
        });

        // queue:monitor dispatches this event when a queue exceeds --max.
        Event::listen(QueueBusy::class, static function (QueueBusy $event): void {
            Log::warning('queue.busy', [
                'connection' => $event->connectionName,
                'queue' => $event->queue,
                'size' => $event->size,
            ]);
        });

        // A failed credential-mail job is security-relevant: the alert or
        // reset link never arrived. Log the job class, queue and exception
        // class only — never the serialized payload, which can contain PII.
        Queue::failing(static function (JobFailed $event): void {
            Log::critical('queue.job_failed', [
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'job' => $event->job->resolveName(),
                'exception' => $event->exception::class,
            ]);
        });

        // A local shell must not wipe a hosted database just because .env
        // points at it.
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, GuardDestructiveCommandsOnRemoteDatabase::class);
        }
    }
}
