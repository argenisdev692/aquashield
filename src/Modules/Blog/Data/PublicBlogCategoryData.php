<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Modules\Blog\Models\BlogCategory;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class PublicBlogCategoryData extends Data
{
    public function __construct(
        public string $uuid,
        public string $blogCategoryName,
        public string $blogCategorySlug,
        public ?string $blogCategoryDescription,
        public ?string $imageUrl,
    ) {}

    public static function fromModel(BlogCategory $category, StoragePort $storage): self
    {
        $image = $category->blog_category_image;

        return new self(
            uuid: $category->uuid,
            blogCategoryName: $category->blog_category_name,
            blogCategorySlug: $category->blog_category_slug,
            blogCategoryDescription: $category->blog_category_description,
            imageUrl: $image === null ? null : $storage->publicUrl($image),
        );
    }
}
