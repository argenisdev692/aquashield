<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Modules\Blog\Models\BlogCategory;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class BlogCategoryData extends Data
{
    public function __construct(
        public string $uuid,
        public string $blogCategoryName,
        public string $blogCategorySlug,
        public ?string $blogCategoryDescription,
        public ?string $blogCategoryImage,
        public ?string $imageUrl,
        public string $status,
        /*
         * Eager-loaded (`withCount`) by the list and detail queries; the
         * fallback keeps a freshly written model (API store/update/restore)
         * from reporting a false zero.
         */
        public int $postsCount,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(BlogCategory $category, StoragePort $storage): self
    {
        $image = $category->blog_category_image;
        $author = $category->relationLoaded('user') ? $category->user : null;

        return new self(
            uuid: $category->uuid,
            blogCategoryName: $category->blog_category_name,
            blogCategorySlug: $category->blog_category_slug,
            blogCategoryDescription: $category->blog_category_description,
            blogCategoryImage: $image,
            imageUrl: $image === null ? null : $storage->publicUrl($image),
            status: $category->status,
            postsCount: isset($category->posts_count)
                ? (int) $category->posts_count
                : $category->posts()->count(),
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            /*
             * ISO-8601 with the offset, not `toDateTimeString()`. The app
             * timezone is UTC and the browser renders these in the viewer's
             * zone: a zone-less "Y-m-d H:i:s" is parsed as LOCAL time and
             * every timestamp outside UTC is displayed shifted. Same contract
             * as ActivityEntryData and ManagedUserData.
             */
            createdAt: $category->created_at?->toIso8601String(),
            updatedAt: $category->updated_at?->toIso8601String(),
            deletedAt: $category->deleted_at?->toIso8601String(),
        );
    }

    /**
     * @param iterable<BlogCategory> $categories
     * @return list<self>
     */
    public static function fromModels(iterable $categories, StoragePort $storage): array
    {
        $data = [];

        foreach ($categories as $category) {
            $data[] = self::fromModel($category, $storage);
        }

        return $data;
    }
}
