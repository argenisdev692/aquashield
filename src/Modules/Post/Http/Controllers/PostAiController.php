<?php

declare(strict_types=1);

namespace Modules\Post\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Post\Application\Commands\StartPostContentGenerationHandler;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostMutationErrorData;
use Modules\Post\Application\DTOs\SuggestPostTopicsData;
use Modules\Post\Application\Ports\PostTopicIdeatorPort;
use Modules\Post\Application\Queries\GetPostAiGenerationHandler;
use Modules\Post\Domain\Enums\PostImageMode;
use Modules\Post\Domain\Exceptions\PostGenerationUnavailableException;
use Modules\Post\Http\Requests\GeneratePostContentRequest;
use Modules\Post\Http\Requests\SuggestPostTopicsRequest;
use Throwable;

/**
 * XHR-only AI actions shared by the staff studio (`/posts/ai/*`, session guard)
 * and the token API (`/api/posts/ai/*`, Sanctum). Both surfaces carry
 * `permission:CREATE_POST` plus a tight `throttle:` because each call is a real,
 * billed provider request. The provider name is the only AI input the client
 * chooses; model ids stay pinned in `config/ai.php` so a browser can never send
 * an arbitrary (or mismatched) model to a provider.
 */
final readonly class PostAiController
{
    public function __construct(
        private PostTopicIdeatorPort $ideator,
        private StartPostContentGenerationHandler $start,
        private GetPostAiGenerationHandler $get,
    ) {}

    public function suggestTopics(SuggestPostTopicsRequest $request): JsonResponse
    {
        $payload = $request->validated();
        $payload['provider'] = $this->provider($request->validated('provider'));

        try {
            $ideas = $this->ideator->suggestTopics(SuggestPostTopicsData::from($payload));
        } catch (PostGenerationUnavailableException) {
            return $this->unavailable();
        } catch (InvalidArgumentException $exception) {
            return response()->json(new PostMutationErrorData($exception->getMessage()), 422);
        } catch (Throwable $exception) {
            Log::warning('post.ai.topics_failed', ['exception' => $exception::class]);

            return $this->unavailable();
        }

        return response()->json(['data' => $ideas]);
    }

    public function generateContent(GeneratePostContentRequest $request): JsonResponse
    {
        $provider = $this->provider($request->validated('provider'));

        $data = new GeneratePostContentData(
            topic: (string) $request->validated('topic'),
            provider: $provider,
            model: $this->modelFor($provider),
            angle: $request->validated('angle'),
            keyTrend: $request->validated('key_trend'),
            imageMode: $request->has('image_mode')
                ? PostImageMode::from((string) $request->validated('image_mode'))
                : PostImageMode::Full,
        );

        return response()->json(['data' => $this->start->handle($data, $this->user($request))], 202);
    }

    public function generationStatus(string $uuid, Request $request): JsonResponse
    {
        $generation = $this->get->handle($uuid, $this->user($request));

        abort_if($generation === null, 404);

        return response()->json(['data' => $generation]);
    }

    /**
     * The validated provider wins; otherwise the configured default writer.
     * Validation already rejected unknown or unconfigured providers.
     */
    private function provider(mixed $validated): string
    {
        return is_string($validated) && $validated !== ''
            ? $validated
            : (string) config('ai.post.text_provider', 'anthropic');
    }

    private function modelFor(string $provider): string
    {
        $models = config('ai.post.text_models', []);
        $model = is_array($models) ? ($models[$provider] ?? null) : null;

        if (is_string($model) && $model !== '') {
            return $model;
        }

        return (string) config('ai.post.text_model', 'claude-sonnet-5-5');
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(
            new PostMutationErrorData('AI assistance is temporarily unavailable. Please try again shortly.'),
            503,
        );
    }

    private function user(Request $request): Authenticatable
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            abort(401);
        }

        return $user;
    }
}
