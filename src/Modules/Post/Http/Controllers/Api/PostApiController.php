<?php

declare(strict_types=1);

namespace Modules\Post\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Post\Application\Commands\BulkDeletePostsHandler;
use Modules\Post\Application\Commands\BulkRestorePostsHandler;
use Modules\Post\Application\Commands\CreatePostHandler;
use Modules\Post\Application\Commands\DeletePostHandler;
use Modules\Post\Application\Commands\RestorePostHandler;
use Modules\Post\Application\Commands\StartPostContentGenerationHandler;
use Modules\Post\Application\Commands\UpdatePostHandler;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostFilterData;
use Modules\Post\Application\DTOs\PostInputData;
use Modules\Post\Application\DTOs\PostMutationErrorData;
use Modules\Post\Application\DTOs\PostMutationResultData;
use Modules\Post\Application\DTOs\SuggestPostTopicsData;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Application\Ports\PostTopicIdeatorPort;
use Modules\Post\Application\Queries\GetPostAiGenerationHandler;
use Modules\Post\Domain\Enums\PostImageMode;
use Modules\Post\Domain\Exceptions\InvalidPostStateException;
use Modules\Post\Domain\Exceptions\PostGenerationUnavailableException;
use Modules\Post\Domain\Exceptions\PostNotFoundException;
use Modules\Post\Http\Requests\GeneratePostContentRequest;
use Modules\Post\Http\Requests\StorePostRequest;
use Modules\Post\Http\Requests\SuggestPostTopicsRequest;
use Modules\Post\Http\Requests\UpdatePostRequest;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Support\Pagination;
use Throwable;

final readonly class PostApiController
{
    #[QueryParameter('per_page', description: 'Rows per page, clamped to 1–100.', type: 'int', default: 15)]
    public function index(Request $request, PostFilterData $filters, PostRepositoryPort $posts): JsonResponse
    {
        return response()->json($posts->paginate(
            $filters,
            min(max($request->integer('per_page', Pagination::DEFAULT_PER_PAGE), 1), Pagination::MAX_PER_PAGE),
            min(max($request->integer('page', 1), 1), Pagination::MAX_PAGE),
        ));
    }

    public function show(string $uuid, PostRepositoryPort $posts): JsonResponse
    {
        $post = $posts->findByUuid($uuid);

        abort_if($post === null, 404);

        return response()->json(['data' => $post]);
    }

    public function store(StorePostRequest $request, CreatePostHandler $create): JsonResponse
    {
        $user = $this->user($request);

        try {
            $post = $create->handle(
                PostInputData::from($request->validated()),
                (int) $user->getAuthIdentifier(),
                $request->file('cover_image'),
            );
        } catch (InvalidArgumentException|InvalidPostStateException $exception) {
            return response()->json(new PostMutationErrorData($exception->getMessage()), 422);
        }

        return response()->json(['data' => $post], 201);
    }

    public function update(UpdatePostRequest $request, string $uuid, UpdatePostHandler $update): JsonResponse
    {
        $user = $this->user($request);

        try {
            $post = $update->handle(
                $uuid,
                PostInputData::from($request->validated()),
                (int) $user->getAuthIdentifier(),
                $request->file('cover_image'),
            );
        } catch (PostNotFoundException) {
            abort(404);
        } catch (InvalidArgumentException|InvalidPostStateException $exception) {
            return response()->json(new PostMutationErrorData($exception->getMessage()), 422);
        }

        return response()->json(['data' => $post]);
    }

    public function destroy(string $uuid, DeletePostHandler $delete): JsonResponse
    {
        abort_unless($delete->handle($uuid), 404);

        return response()->json(new PostMutationResultData(success: true, affected: 1));
    }

    public function restore(string $uuid, RestorePostHandler $restore): JsonResponse
    {
        abort_unless($restore->handle($uuid), 404);

        return response()->json(new PostMutationResultData(success: true, affected: 1));
    }

    public function bulkDelete(BulkUuidsData $data, BulkDeletePostsHandler $delete): JsonResponse
    {
        return response()->json(new PostMutationResultData(success: true, affected: $delete->handle($data)));
    }

    public function bulkRestore(BulkUuidsData $data, BulkRestorePostsHandler $restore): JsonResponse
    {
        return response()->json(new PostMutationResultData(success: true, affected: $restore->handle($data)));
    }

    public function suggestTopics(SuggestPostTopicsRequest $request, PostTopicIdeatorPort $ideator): JsonResponse
    {
        try {
            $ideas = $ideator->suggestTopics(SuggestPostTopicsData::from($request->validated()));
        } catch (PostGenerationUnavailableException) {
            return response()->json(
                new PostMutationErrorData('AI assistance is temporarily unavailable. Please try again shortly.'),
                503,
            );
        } catch (InvalidArgumentException $exception) {
            return response()->json(new PostMutationErrorData($exception->getMessage()), 422);
        } catch (Throwable $exception) {
            Log::warning('post.ai.topics_failed', ['exception' => $exception::class]);

            return response()->json(
                new PostMutationErrorData('AI assistance is temporarily unavailable. Please try again shortly.'),
                503,
            );
        }

        return response()->json(['data' => $ideas]);
    }

    public function generateContent(GeneratePostContentRequest $request, StartPostContentGenerationHandler $start): JsonResponse
    {
        $data = new GeneratePostContentData(
            topic: (string) $request->validated('topic'),
            provider: (string) config('ai.post.text_provider', 'anthropic'),
            model: (string) config('ai.post.text_model', 'claude-sonnet-5-5'),
            angle: $request->validated('angle'),
            keyTrend: $request->validated('key_trend'),
            imageMode: $request->has('image_mode')
                ? PostImageMode::from((string) $request->validated('image_mode'))
                : PostImageMode::Full,
        );

        return response()->json(['data' => $start->handle($data, $this->user($request))], 202);
    }

    public function generationStatus(string $uuid, Request $request, GetPostAiGenerationHandler $get): JsonResponse
    {
        $generation = $get->handle($uuid, $this->user($request));

        abort_if($generation === null, 404);

        return response()->json(['data' => $generation]);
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
