<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Server-owned choices for the staff AI studio. Only provider names, pinned
 * model ids and budget numbers cross the boundary — never credentials, base
 * URLs or provider error details (OWASP LLM02).
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PostAiOptionsData extends Data
{
    /** @param list<PostAiProviderOptionData> $providers */
    public function __construct(
        public array $providers,
        public string $defaultProvider,
        public string $imageProvider,
        public string $imageModel,
        public string $imageSize,
        public int $maxIterations,
        public int $dailyGenerations,
        public int $dailyTopicRequests,
    ) {}
}
