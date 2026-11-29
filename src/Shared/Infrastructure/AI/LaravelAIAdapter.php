<?php

declare(strict_types=1);

namespace Shared\Infrastructure\AI;

use Illuminate\Support\Facades\Log;
use Laravel\Ai\Image;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Shared\Infrastructure\Resilience\CircuitBreaker\CircuitBreakerInterface;
use Throwable;

/**
 * @see AIClientInterface
 */
final readonly class LaravelAIAdapter implements AIClientInterface
{
    private const int DEFAULT_TIMEOUT_SECONDS = 60;

    public function __construct(private CircuitBreakerInterface $breaker) {}

    public function generateStructured(
        string $agentClass,
        string $prompt,
        ?string $provider = null,
        ?string $model = null,
        ?int $timeoutSeconds = null,
    ): StructuredAgentResponse {
        return $this->breaker->call(
            'ai:structured:'.($provider ?? 'default'),
            function () use ($agentClass, $prompt, $provider, $model, $timeoutSeconds) {
                try {
                    $response = app($agentClass)->prompt(
                        $prompt,
                        provider: $provider,
                        model: $model,
                        timeout: $timeoutSeconds ?? self::DEFAULT_TIMEOUT_SECONDS,
                    );

                    if (! $response instanceof StructuredAgentResponse) {
                        throw new \UnexpectedValueException(sprintf(
                            'Expected %s from structured agent %s, received %s.',
                            StructuredAgentResponse::class,
                            $agentClass,
                            $response::class,
                        ));
                    }

                    return $response;
                } catch (Throwable $e) {
                    Log::error('ai.structured_generation_failed', [
                        'agent' => mb_substr($agentClass, 0, 255),
                        'provider' => $provider === null ? null : mb_substr($provider, 0, 64),
                        'exception' => $e::class,
                    ]);

                    throw $e;
                }
            },
        );
    }

    public function generateImage(string $prompt, ?string $provider = null, string $size = '1:1', string $quality = 'high', ?string $model = null, ?int $timeoutSeconds = null): array
    {
        return $this->breaker->call(
            'ai:image:'.($provider ?? 'default'),
            function () use ($prompt, $provider, $size, $quality, $model, $timeoutSeconds): array {
                try {
                    $image = Image::of($prompt)
                        ->size($size)
                        ->quality($quality)
                        ->timeout($timeoutSeconds ?? self::DEFAULT_TIMEOUT_SECONDS)
                        ->generate(provider: $provider, model: $model)
                        ->firstImage();

                    return [
                        'base64' => $image->image,
                        'mime' => $image->mime(),
                    ];
                } catch (Throwable $e) {
                    Log::error('ai.image_generation_failed', [
                        'provider' => $provider === null ? null : mb_substr($provider, 0, 64),
                        'size' => mb_substr($size, 0, 16),
                        'quality' => mb_substr($quality, 0, 32),
                        'model' => $model === null ? null : mb_substr($model, 0, 128),
                        'timeout_seconds' => $timeoutSeconds ?? self::DEFAULT_TIMEOUT_SECONDS,
                        'exception' => $e::class,
                    ]);

                    throw $e;
                }
            },
        );
    }
}
