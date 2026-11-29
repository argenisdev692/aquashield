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
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $category->created_at?->toDateTimeString(),
            updatedAt: $category->updated_at?->toDateTimeString(),
            deletedAt: $category->deleted_at?->toDateTimeString(),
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
