<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

final readonly class SceneVideoTask
{
    public function __construct(
        public string $providerTaskId,
        public string $status,
        public int $progress = 0,
        public ?string $outputUrl = null,
        public ?string $error = null,
    ) {}
}
