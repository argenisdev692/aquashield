<?php

declare(strict_types=1);

namespace Modules\Post\Domain\Ports;

use Modules\Post\Domain\Enums\PostAiGenerationStatus;

interface PostGenerationProgressPort
{
    public function report(
        ?string $generationUuid,
        PostAiGenerationStatus $status,
        string $message,
        int $progress,
        int $iteration = 0,
    ): void;
}
