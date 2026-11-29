<?php

declare(strict_types=1);

namespace Modules\Blog\Queries;

use Modules\Blog\Data\PublicBlogCategoryCollectionData;
use Modules\Blog\Data\PublicBlogCategoryData;
use Modules\Blog\Data\PublicBlogCategoryFilterData;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Support\BlogCategoryCache;
use Shared\Domain\Ports\StoragePort;

final readonly class PublicBlogCategoryQuery
{
    private const array PUBLIC_COLUMNS = [
        'uuid',
        'blog_category_name',
        'blog_category_slug',
        'blog_category_description',
        'blog_category_image',
        'status',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function __construct(private StoragePort $storage) {}

    public function paginate(PublicBlogCategoryFilterData $filters): PublicBlogCategoryCollectionData
    {
        $perPage = min($filters->perPage, 100);

        /** @var array<string, mixed> $payload */
        $payload = BlogCategoryCache::remember(
            "page.{$filters->page}.per_page.{$perPage}",
            fn (): array => PublicBlogCategoryCollectionData::fromPaginator(
                BlogCategory::query()
                    ->select(self::PUBLIC_COLUMNS)
                    ->where('status', BlogCategory::STATUS_ACTIVE)
                    ->orderBy('blog_category_name')
                    ->orderBy('uuid')
                    ->paginate($perPage, ['*'], 'page', $filters->page),
                $this->storage,
            )->toArray(),
        );

        return PublicBlogCategoryCollectionData::from($payload);
    }

    public function findByUuid(string $uuid): ?PublicBlogCategoryData
    {
        /** @var array<string, mixed>|null $payload */
        $payload = BlogCategoryCache::remember(
            "detail.{$uuid}",
            function () use ($uuid): ?array {
                $category = $this->findActive($uuid);

                return $category === null
                    ? null
                    : PublicBlogCategoryData::fromModel($category, $this->storage)->toArray();
            },
        );

        return $payload === null ? null : PublicBlogCategoryData::from($payload);
    }

    private function findActive(string $uuid): ?BlogCategory
    {
        return BlogCategory::query()
            ->select(self::PUBLIC_COLUMNS)
            ->whereUuid($uuid)
            ->where('status', BlogCategory::STATUS_ACTIVE)
            ->first();
    }
}
