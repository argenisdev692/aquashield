<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

final readonly class SceneAssemblyInput
{
    public function __construct(
        public string $videoPath,
        public ?string $voiceoverPath,
        public int $startTime,
        public int $endTime,
        public ?string $subtitle,
    ) {}

    public function duration(): int
    {
        return max(1, $this->endTime - $this->startTime);
    }
}
