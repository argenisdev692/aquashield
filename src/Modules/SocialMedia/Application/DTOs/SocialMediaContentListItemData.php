<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Admin list row for the social media content table.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaContentListItemData extends Data
{
    public function __construct(
        public string $uuid,
        public string $topic,
        public string $status,
        public string $businessGoal,
        public string $funnelStage,
        public string $language,
        public string $provider,
        public ?int $overallScoreAvg,
        public bool $allScoresPass,
        public bool $qualityWarning,
        public ?string $coverImageUrl,
        public ?string $scheduledAt,
        public ?string $publishedAt,
        public string $createdAt,
        public ?string $authorName,
        public bool $isSuspended,
    ) {}
}
