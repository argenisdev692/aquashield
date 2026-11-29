<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class PostPublicData extends Data
{
    public function __construct(
        public string $uuid,
        public string $title,
        public string $slug,
        public ?string $excerpt,
        public ?string $content,
        public ?string $coverImageUrl,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?string $metaKeywords,
        public PostCategoryData $category,
        public ?string $publishedAt,
    ) {}
}
