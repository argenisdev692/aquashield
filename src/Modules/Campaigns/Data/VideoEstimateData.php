<?php

declare(strict_types=1);

namespace Modules\Campaigns\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class VideoEstimateData extends Data
{
    public function __construct(
        public int $sceneCount,
        public int $totalSeconds,
        public int $estimatedCostMinor,
        public string $model,
        public string $resolution,
        public string $hash,
    ) {}
}
