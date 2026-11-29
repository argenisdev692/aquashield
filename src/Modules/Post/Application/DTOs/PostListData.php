<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Modules\Post\Domain\Enums\PostStatus;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * List projection for the admin post index. Full article bodies are deliberately
 * excluded; a 100-row page would otherwise serialize up to 10 million characters.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PostListData extends Data
{
    public function __construct(
        public string $uuid,
        public string $title,
        public string $slug,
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
