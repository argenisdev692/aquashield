<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One persisted idea — AI-suggested or manually entered.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaIdeaData extends Data
{
    public function __construct(
        public string $uuid,
        public ?string $niche,
        public string $title,
        public ?string $angle,
        public ?string $hook,
        public ?string $keyTrend,
        public ?string $audience,
        public ?string $platform,
        public ?string $funnelStage,
        public ?string $businessGoal,
        public string $source,
        public string $createdAt,
        public string $updatedAt,
    ) {}
}
