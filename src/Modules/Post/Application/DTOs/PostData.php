<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Modules\Post\Domain\Enums\PostStatus;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class PostData extends Data
{
    public function __construct(
        public string $uuid,
        public string $title,
        public string $slug,
        public string $content,
        public ?string $excerpt,
        public ?string $coverImageUrl,
        public ?string $metaTitle,
        public ?string $metaDescription,
        public ?string $metaKeywords,
        public PostCategoryData $category,
        public ?string $authorUuid,
        public ?string $authorName,
        public PostStatus $status,
        public ?string $scheduledAt,
        public ?string $publishedAt,
        public bool $isAiGenerated,
        public ?string $aiProvider,
        public ?int $seoScore,
        public ?int $eeatScore,
        public ?int $humanWritingIndex,
        public ?int $aiDetectionRisk,
        public bool $isDeleted,
    ) {}
}
