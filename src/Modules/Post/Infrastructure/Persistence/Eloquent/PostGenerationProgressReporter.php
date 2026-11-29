<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Persistence\Eloquent;

use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Ports\PostGenerationProgressPort;

final readonly class PostGenerationProgressReporter implements PostGenerationProgressPort
{
    public function __construct(private PostAiGenerationRepositoryPort $generations) {}

    public function report(
        ?string $generationUuid,
        PostAiGenerationStatus $status,
        string $message,
        int $progress,
        int $iteration = 0,
    ): void {
        if ($generationUuid !== null) {
            $this->generations->markProgress(
                $generationUuid,
                $status->value,
                $message,
                clamp($progress, 0, 100),
                $iteration,
            );
        }
    }
}
