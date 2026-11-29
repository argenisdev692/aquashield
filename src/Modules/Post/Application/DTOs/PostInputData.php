<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class PostInputData extends Data
{
    public function __construct(
        public string $title,
        public string $content,
        public ?string $excerpt,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?string $metaKeywords,
        public string $categoryUuid,
        public string $status = 'draft',
        public ?string $scheduledAt = null,
        public ?string $coverImagePath = null,
        public bool $removeCover = false,
        public ?string $generationUuid = null,
    ) {}
}
