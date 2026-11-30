<?php

declare(strict_types=1);

namespace Modules\Post\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;
use Modules\Post\Application\Commands\BulkDeletePostsHandler;
use Modules\Post\Application\Commands\BulkRestorePostsHandler;
use Modules\Post\Application\Commands\CreatePostHandler;
use Modules\Post\Application\Commands\DeletePostHandler;
use Modules\Post\Application\Commands\RestorePostHandler;
use Modules\Post\Application\Commands\UpdatePostHandler;
use Modules\Post\Application\DTOs\PostAiOptionsData;
use Modules\Post\Application\DTOs\PostAiProviderOptionData;
use Modules\Post\Application\DTOs\PostFilterData;
use Modules\Post\Application\DTOs\PostInputData;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Domain\Exceptions\InvalidPostStateException;
use Modules\Post\Domain\Exceptions\PostNotFoundException;
use Modules\Post\Domain\Services\PostContentQualityEvaluator;
use Modules\Post\Http\Requests\StorePostRequest;
use Modules\Post\Http\Requests\UpdatePostRequest;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Support\Pagination;

final readonly class PostController
{
    public function __construct(private PostRepositoryPort $posts) {}

    public function index(Request $request): InertiaResponse
    {
        try {
            $filters = PostFilterData::forTableQuery($request->query());
        } catch (InvalidArgumentException $exception) {
            $key = str_contains($exception->getMessage(), 'filter parameter') ? 'filter' : 'sort';

            throw ValidationException::withMessages([$key => $exception->getMessage()]);
        }

        $posts = $this->posts->paginate(
            $filters,
            min(max($request->integer('per_page', Pagination::DEFAULT_PER_PAGE), 1), Pagination::MAX_PER_PAGE),
            min(max($request->integer('page', 1), 1), Pagination::MAX_PAGE),
        );

        return inertia('Posts/Index', [
            'posts' => $posts,
            'filters' => $filters,
            'categoryOptions' => $this->posts->activeCategories(),
            ...$this->abilities($this->actor($request)),
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $actor = $this->actor($request);

        return inertia('Posts/Create', [
            'categoryOptions' => $this->posts->activeCategories(),
            'aiOptions' => $this->aiOptions(),
            'returnTo' => $this->returnTo($actor, null),
        ]);
    }

    public function show(Request $request, string $uuid): InertiaResponse
    {
        $post = $this->posts->findByUuid($uuid) ?? abort(404);
        $actor = $this->actor($request);
        $deleted = $post->isDeleted;

        return inertia('Posts/Show', [
            'post' => ['data' => $post],
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdatePost->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeletePost->value),
            'canRestore' => $deleted && $actor->can(Permission::RestorePost->value),
            'returnTo' => $actor->can(Permission::ViewAnyPost->value)
                ? route('posts.index', absolute: false)
                : route('dashboard', absolute: false),
        ]);
    }

    public function edit(Request $request, string $uuid): InertiaResponse
    {
        $post = $this->posts->findLiveByUuid($uuid) ?? abort(404);
        $actor = $this->actor($request);

        return inertia('Posts/Edit', [
            'post' => ['data' => $post],
            'categoryOptions' => $this->posts->activeCategories(),
            'aiOptions' => $this->aiOptions(),
            'returnTo' => $this->returnTo($actor, $uuid),
        ]);
    }

    public function store(StorePostRequest $request, CreatePostHandler $create): RedirectResponse
    {
        $actor = $this->actor($request);

        try {
            $post = $create->handle(
                PostInputData::from($request->validated()),
                (int) $actor->id,
                $request->file('cover_image'),
            );
        } catch (InvalidArgumentException|InvalidPostStateException $exception) {
            throw ValidationException::withMessages(['message' => $exception->getMessage()]);
        }

        return redirect($this->returnTo($actor, $post->uuid))
            ->with('status', 'Post created.');
    }

    public function update(UpdatePostRequest $request, string $uuid, UpdatePostHandler $update): RedirectResponse
    {
        $actor = $this->actor($request);

        try {
            $post = $update->handle(
                $uuid,
                PostInputData::from($request->validated()),
                (int) $actor->id,
                $request->file('cover_image'),
            );
        } catch (PostNotFoundException) {
            abort(404);
        } catch (InvalidArgumentException|InvalidPostStateException $exception) {
            throw ValidationException::withMessages(['message' => $exception->getMessage()]);
        }

        return redirect($this->returnTo($actor, $post->uuid))
            ->with('status', 'Post updated.');
    }

    public function destroy(string $uuid, DeletePostHandler $delete): RedirectResponse
    {
        abort_unless($delete->handle($uuid), 404);

        return back()->with('status', 'Post deleted.');
    }

    public function restore(string $uuid, RestorePostHandler $restore): RedirectResponse
    {
        abort_unless($restore->handle($uuid), 404);

        return back()->with('status', 'Post restored.');
    }

    public function bulkDelete(BulkUuidsData $data, BulkDeletePostsHandler $delete): RedirectResponse
    {
        $affected = $delete->handle($data);

        return back()->with('status', $this->summary($affected, 'post deleted', 'posts deleted'));
    }

    public function bulkRestore(BulkUuidsData $data, BulkRestorePostsHandler $restore): RedirectResponse
    {
        $affected = $restore->handle($data);

        return back()->with('status', $this->summary($affected, 'post restored', 'posts restored'));
    }

    /** @return array<string, bool> */
    private function abilities(User $actor): array
    {
        return [
            'canCreate' => $actor->can(Permission::CreatePost->value),
            'canView' => $actor->can(Permission::ViewPost->value),
            'canUpdate' => $actor->can(Permission::UpdatePost->value),
            'canDelete' => $actor->can(Permission::DeletePost->value),
            'canRestore' => $actor->can(Permission::RestorePost->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeletePost->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestorePost->value),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function returnTo(User $actor, ?string $uuid): string
    {
        if ($uuid !== null && $actor->can(Permission::ViewPost->value)) {
            return route('posts.show', ['uuid' => $uuid], absolute: false);
        }

        if ($actor->can(Permission::ViewAnyPost->value)) {
            return route('posts.index', absolute: false);
        }

        if ($uuid !== null && $actor->can(Permission::UpdatePost->value)) {
            return route('posts.edit', ['uuid' => $uuid], absolute: false);
        }

        return route('dashboard', absolute: false);
    }

    private function summary(int $affected, string $singular, string $plural): string
    {
        return $affected.' '.($affected === 1 ? $singular : $plural).'.';
    }

    /**
     * Safe, server-owned AI choices for the studio. Only provider names, pinned
     * model ids and budget numbers cross the boundary — never credentials or
     * base URLs.
     */
    private function aiOptions(): PostAiOptionsData
    {
        $default = (string) config('ai.post.text_provider', 'anthropic');
        $evaluator = (string) config('ai.post.evaluation_provider', 'openai');
        $models = config('ai.post.text_models', []);
        $labels = [
            'anthropic' => 'Anthropic',
            'openai' => 'OpenAI',
            'gemini' => 'Google Gemini',
        ];
        $providers = [];

        foreach (is_array($models) ? $models : [] as $value => $model) {
            $value = (string) $value;

            if ($value === '' || ! is_string($model) || $model === '') {
                continue;
            }

            $providers[] = new PostAiProviderOptionData(
                value: $value,
                label: ($labels[$value] ?? Str::headline($value)).' · '.$model,
                model: $model,
                isDefault: $value === $default,
                configured: filled(config("ai.providers.{$value}.key")),
                reservedForEvaluation: $value === $evaluator,
            );
        }

        return new PostAiOptionsData(
            providers: $providers,
            defaultProvider: $default,
            imageProvider: (string) config('ai.post.image_provider', 'openai'),
            imageModel: (string) config('ai.post.image_model', 'gpt-image-2.6-sunburst'),
            imageSize: (string) config('ai.post.image_size', '3:2'),
            maxIterations: PostContentQualityEvaluator::MAX_ITERATIONS,
            dailyGenerations: (int) config('ai.post.daily_generations', 20),
            dailyTopicRequests: (int) config('ai.post.daily_topic_requests', 40),
        );
    }
}
