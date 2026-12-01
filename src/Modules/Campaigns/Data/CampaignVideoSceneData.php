<?php

declare(strict_types=1);

namespace Modules\Campaigns\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One storyboard row. Times are whole seconds; the validator enforces that the
 * rows form one contiguous timeline whose total equals the target duration.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class CampaignVideoSceneData extends Data
{
    public function __construct(
        public int $sceneNumber,
        public int $startTime,
        public int $endTime,
        public int $duration,
        public string $voiceover,
        public string $visualDescription,
        public string $imagePrompt,
        public string $videoPrompt,
        public string $onScreenText,
        public string $transition,
    ) {}
}
