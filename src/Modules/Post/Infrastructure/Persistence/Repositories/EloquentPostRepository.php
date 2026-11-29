<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Persistence\Repositories;

use Closure;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Application\DTOs\PostCategoryData;
use Modules\Post\Application\DTOs\PostCollectionData;
use Modules\Post\Application\DTOs\PostData;
use Modules\Post\Application\DTOs\PostFilterData;
use Modules\Post\Application\DTOs\PostListData;
use Modules\Post\Application\DTOs\PostPageMetaData;
use Modules\Post\Application\DTOs\PostPublicCollectionData;
use Modules\Post\Application\DTOs\PostPublicData;
use Modules\Post\Application\DTOs\PostWriteData;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Domain\Enums\PostStatus;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;
use Modules\Post\Infrastructure\Persistence\Eloquent\Support\PostSearch;
use RuntimeException;

final readonly class EloquentPostRepository implements PostRepositoryPort
{
    private const int PUBLISH_BATCH = 500;

    public function paginate(PostFilterData $filters, int $perPage, int $page): PostCollectionData
    {
        $query = PostEloquentModel::query()
            ->when($filters->trashed, fn ($query) => $query->onlyTrashed())
            ->applyFilters($filters)
            ->with(['category' => $this->adminCategoryEagerLoad(), 'user:id,uuid,first_name,last_name'])
            ->select([
                'id', 'uuid', 'post_title', 'post_title_slug', 'post_excerpt', 'post_cover_image',
                'meta_title', 'meta_description', 'meta_keywords', 'category_id', 'user_id', 'post_status',
                'scheduled_at', 'published_at', 'is_ai_generated', 'ai_provider', 'seo_score', 'eeat_score',
                'human_writing_index', 'ai_detection_risk', 'created_at', 'updated_at', 'deleted_at',
            ])
            ->orderBy($filters->resolvedSortField(), $filters->resolvedSortDirection());

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return new PostCollectionData(
            data: $paginator->getCollection()->map(fn (PostEloquentModel $post): PostListData => $this->toListData($post))->values()->all(),
            meta: new PostPageMetaData(
                currentPage: $paginator->currentPage(),
                perPage: $paginator->perPage(),
                total: $paginator->total(),
                lastPage: $paginator->lastPage(),
            ),
        );
    }

    public function findByUuid(string $uuid): ?PostData
    {
        $post = PostEloquentModel::withTrashed()
            ->with(['category' => $this->adminCategoryEagerLoad(), 'user:id,uuid,first_name,last_name'])
            ->where('uuid', $uuid)
            ->first();

        return $post === null ? null : $this->toData($post);
    }

    public function findLiveByUuid(string $uuid): ?PostData
    {
        $post = PostEloquentModel::query()
            ->with(['category' => $this->adminCategoryEagerLoad(), 'user:id,uuid,first_name,last_name'])
            ->where('uuid', $uuid)
            ->first();

        return $post === null ? null : $this->toData($post);
    }

    public function publicPage(
        ?string $categoryUuid,
        ?string $search,
        string $sort,
        int $perPage,
        int $page,
    ): PostPublicCollectionData {
        $query = PostEloquentModel::query()
            ->publiclyVisible()
            ->with('category:id,uuid,blog_category_name,blog_category_slug')
            ->when($categoryUuid !== null, fn ($query) => $query->whereHas('category', fn ($category) => $category->where('uuid', $categoryUuid)))
            ->when($search !== null, fn ($query) => PostSearch::apply($query, $search))
            ->select([
                'id', 'uuid', 'post_title', 'post_title_slug', 'post_excerpt', 'post_cover_image',
                'meta_title', 'meta_description', 'meta_keywords', 'category_id', 'post_status',
                'scheduled_at', 'published_at', 'created_at',
            ]);

        $query = match ($sort) {
            'oldest' => $query->orderByRaw('COALESCE(published_at, scheduled_at) ASC')->orderBy('id'),
            'title' => $query->orderBy('post_title')->orderBy('id'),
            default => $query->orderByRaw('COALESCE(published_at, scheduled_at) DESC')->orderByDesc('id'),
        };

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return new PostPublicCollectionData(
            data: $paginator->getCollection()->map(fn (PostEloquentModel $post): PostPublicData => $this->toPublicData($post))->values()->all(),
            meta: new PostPageMetaData(
                currentPage: $paginator->currentPage(),
                perPage: $paginator->perPage(),
                total: $paginator->total(),
                lastPage: $paginator->lastPage(),
            ),
        );
    }

    public function findPublicBySlug(string $slug): ?PostPublicData
    {
        $post = PostEloquentModel::query()
            ->publiclyVisible()
            ->with('category:id,uuid,blog_category_name,blog_category_slug')
            ->where('post_title_slug', $slug)
            ->first();

        return $post === null ? null : $this->toPublicData($post, true);
    }

    public function categoryIsActive(string $uuid): bool
    {
        return BlogCategory::query()->where('uuid', $uuid)->where('status', BlogCategory::STATUS_ACTIVE)->exists();
    }

    /** @return list<PostCategoryData> */
    public function activeCategories(): array
    {
        return BlogCategory::query()
            ->where('status', BlogCategory::STATUS_ACTIVE)
            ->orderBy('blog_category_name')
            ->orderBy('uuid')
            ->get(['uuid', 'blog_category_name', 'blog_category_slug'])
            ->map(fn (BlogCategory $category): PostCategoryData => new PostCategoryData(
                uuid: $category->uuid,
                name: $category->blog_category_name,
                slug: $category->blog_category_slug,
            ))
            ->values()
            ->all();
    }

    public function create(PostWriteData $data): PostData
    {
        $base = Str::slug($data->title) ?: 'post';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $attempt, $base): PostData {
                    $post = new PostEloquentModel;
                    $post->fill([
                        ...($data->uuid === null ? [] : ['uuid' => $data->uuid]),
                        'post_title' => $data->title,
                        'post_title_slug' => $attempt === 1 ? $base : "{$base}-{$attempt}",
                        'post_content' => $data->content,
                        'post_excerpt' => $data->excerpt,
                        'post_cover_image' => $data->coverImagePath,
                        'meta_title' => $data->metaTitle,
                        'meta_description' => $data->metaDescription,
                        'meta_keywords' => $data->metaKeywords,
                        'category_id' => $this->categoryId($data->categoryUuid),
                        'user_id' => $data->userId,
                        'post_status' => $data->status,
                        'scheduled_at' => $data->scheduledAt,
                        'published_at' => $data->publishedAt,
                        'is_ai_generated' => $data->isAiGenerated,
                        'ai_provider' => $data->aiProvider,
                        'ai_generated_at' => $data->aiGeneratedAt,
                        'seo_score' => $data->seoScore,
                        'eeat_score' => $data->eeatScore,
                        'human_writing_index' => $data->humanWritingIndex,
                        'ai_detection_risk' => $data->aiDetectionRisk,
                        'ai_scores' => $data->aiScores,
                    ]);

                    $post->save();
                    $post->load([
                        'category' => $this->adminCategoryEagerLoad(),
                        'user:id,uuid,first_name,last_name',
                    ]);

                    return $this->toData($post);
                }, attempts: 3);
            } catch (QueryException $exception) {
                if (! $this->isUniqueViolation($exception) || $attempt === 5) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Unable to allocate a unique post slug.');
    }

    public function update(string $uuid, PostWriteData $data): ?PostData
    {
        return DB::transaction(function () use ($uuid, $data): ?PostData {
            $post = PostEloquentModel::query()
                ->where('uuid', $uuid)
                ->lockForUpdate()
                ->first();

            if ($post === null) {
                return null;
            }

            $attributes = [
                'post_title' => $data->title,
                'post_content' => $data->content,
                'post_excerpt' => $data->excerpt,
                'meta_title' => $data->metaTitle,
                'meta_description' => $data->metaDescription,
                'meta_keywords' => $data->metaKeywords,
                'category_id' => $this->categoryId($data->categoryUuid),
                'post_status' => $data->status,
                'scheduled_at' => $data->scheduledAt,
                'published_at' => $data->publishedAt,
                'is_ai_generated' => $data->isAiGenerated,
                'ai_provider' => $data->aiProvider,
                'seo_score' => $data->seoScore,
                'eeat_score' => $data->eeatScore,
                'human_writing_index' => $data->humanWritingIndex,
                'ai_detection_risk' => $data->aiDetectionRisk,
            ];

            if ($data->coverChanged) {
                $attributes['post_cover_image'] = $data->coverImagePath;
            }

            if ($data->aiGeneratedAt !== null) {
                $attributes['ai_generated_at'] = $data->aiGeneratedAt;
            }

            if ($data->aiScores !== null) {
                $attributes['ai_scores'] = $data->aiScores;
            }

            if ($data->title !== $post->post_title) {
                $base = Str::slug($data->title) ?: 'post';
                $allocated = false;

                for ($attempt = 1; $attempt <= 5; $attempt++) {
                    $slug = $attempt === 1 ? $base : "{$base}-{$attempt}";

                    if (! PostEloquentModel::withTrashed()->where('post_title_slug', $slug)->where('uuid', '!=', $uuid)->exists()) {
                        $attributes['post_title_slug'] = $slug;
                        $allocated = true;
                        break;
                    }
                }

                if (! $allocated) {
                    throw new RuntimeException('Unable to allocate a unique post slug.');
                }
            }

            try {
                $post->update($attributes);
            } catch (QueryException $exception) {
                if ($this->isUniqueViolation($exception)) {
                    throw new InvalidArgumentException('The post title changed while saving. Please retry.');
                }

                throw $exception;
            }

            $post->refresh()->load([
                'category' => $this->adminCategoryEagerLoad(),
                'user:id,uuid,first_name,last_name',
            ]);

            return $this->toData($post);
        }, attempts: 3);
    }

    public function softDelete(string $uuid): bool
    {
        return (bool) PostEloquentModel::query()->where('uuid', $uuid)->delete();
    }

    public function restore(string $uuid): bool
    {
        return (bool) PostEloquentModel::onlyTrashed()->where('uuid', $uuid)->restore();
    }

    /** @param list<string> $uuids */
    public function bulkSoftDelete(array $uuids): int
    {
        return PostEloquentModel::query()->whereIn('uuid', $uuids)->delete();
    }

    /** @param list<string> $uuids */
    public function bulkRestore(array $uuids): int
    {
        return PostEloquentModel::onlyTrashed()->whereIn('uuid', $uuids)->restore();
    }

    public function publishDue(): int
    {
        return DB::transaction(function (): int {
            $due = PostEloquentModel::query()
                ->where('post_status', PostStatus::Scheduled->value)
                ->whereNotNull('scheduled_at')
                ->where('scheduled_at', '<=', now())
                ->orderBy('id')
                ->limit(self::PUBLISH_BATCH)
                ->lockForUpdate()
                ->get();

            foreach ($due as $post) {
                $post->update([
                    'post_status' => PostStatus::Published->value,
                    'published_at' => now(),
                ]);
            }

            return $due->count();
        });
    }

    /** @return Closure(BelongsTo): BelongsTo */
    private function adminCategoryEagerLoad(): Closure
    {
        return static function (BelongsTo $query): BelongsTo {
            $query->getQuery()
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->select(['id', 'uuid', 'blog_category_name', 'blog_category_slug']);

            return $query;
        };
    }

    private function categoryId(string $uuid): int
    {
        $categoryId = BlogCategory::query()
            ->where('uuid', $uuid)
            ->where('status', 'active')
            ->lockForUpdate()
            ->value('id');

        if ($categoryId === null) {
            throw new InvalidArgumentException('The selected blog category is not active.');
        }

        return $categoryId;
    }

    private function toListData(PostEloquentModel $post): PostListData
    {
        $category = $post->category;
        $author = $post->user;

        if ($category === null) {
            throw new RuntimeException('Post category relationship is missing.');
        }

        return new PostListData(
            uuid: $post->uuid,
            title: $post->post_title,
            slug: $post->post_title_slug,
            excerpt: $post->post_excerpt,
            coverImageUrl: $post->cover_image_url,
            metaTitle: $post->meta_title,
            metaDescription: $post->meta_description,
            metaKeywords: $post->meta_keywords,
            category: new PostCategoryData($category->uuid, $category->blog_category_name, $category->blog_category_slug),
            authorUuid: $author?->uuid,
            authorName: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            status: $post->post_status,
            scheduledAt: $post->scheduled_at?->toIso8601String(),
            publishedAt: $post->published_at?->toIso8601String(),
            isAiGenerated: $post->is_ai_generated,
            aiProvider: $post->ai_provider,
            seoScore: $post->seo_score,
            eeatScore: $post->eeat_score,
            humanWritingIndex: $post->human_writing_index,
            aiDetectionRisk: $post->ai_detection_risk,
            isDeleted: $post->trashed(),
        );
    }

    private function toData(PostEloquentModel $post): PostData
    {
        $category = $post->category;
        $author = $post->user;

        if ($category === null) {
            throw new RuntimeException('Post category relationship is missing.');
        }

        return new PostData(
            uuid: $post->uuid,
            title: $post->post_title,
            slug: $post->post_title_slug,
            content: $post->post_content,
            excerpt: $post->post_excerpt,
            coverImageUrl: $post->cover_image_url,
            metaTitle: $post->meta_title,
            metaDescription: $post->meta_description,
            metaKeywords: $post->meta_keywords,
            category: new PostCategoryData($category->uuid, $category->blog_category_name, $category->blog_category_slug),
            authorUuid: $author?->uuid,
            authorName: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            status: $post->post_status,
            scheduledAt: $post->scheduled_at?->toIso8601String(),
            publishedAt: $post->published_at?->toIso8601String(),
            isAiGenerated: $post->is_ai_generated,
            aiProvider: $post->ai_provider,
            seoScore: $post->seo_score,
            eeatScore: $post->eeat_score,
            humanWritingIndex: $post->human_writing_index,
            aiDetectionRisk: $post->ai_detection_risk,
            isDeleted: $post->trashed(),
        );
    }

    private function toPublicData(PostEloquentModel $post, bool $includeContent = false): PostPublicData
    {
        $category = $post->category;

        if ($category === null) {
            throw new RuntimeException('Post category relationship is missing.');
        }

        return new PostPublicData(
            uuid: $post->uuid,
            title: $post->post_title,
            slug: $post->post_title_slug,
            excerpt: $post->post_excerpt,
            content: $includeContent ? $post->post_content : null,
            coverImageUrl: $post->cover_image_url,
            metaTitle: $post->meta_title,
            metaDescription: $post->meta_description,
            metaKeywords: $post->meta_keywords,
            category: new PostCategoryData($category->uuid, $category->blog_category_name, $category->blog_category_slug),
            publishedAt: ($post->published_at ?? $post->scheduled_at ?? $post->created_at)?->toIso8601String(),
        );
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return str_contains(strtolower($exception->getMessage()), 'unique')
            || str_contains(strtolower($exception->getMessage()), 'duplicate');
    }
}
