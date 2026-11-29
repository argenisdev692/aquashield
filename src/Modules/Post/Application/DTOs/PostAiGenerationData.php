<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class PostAiGenerationData extends Data
{
    public function __construct(
        public string $uuid,
        public string $topic,
        public string $provider,
        public string $model,
        public string $imageMode,
        public string $status,
        public string $label,
        public ?string $stageMessage,
        public int $progress,
        public int $iteration,
        public int $maxIterations,
        public bool $isTerminal,
        public ?GeneratedPostContentData $result,
        public ?string $errorMessage,
    ) {}
}
