<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class RenderedCoverImageData extends Data
{
    /**
     * @param array{background: string, content: string} $prompts
     */
    public function __construct(
        public array $prompts,
        public ?string $path = null,
        public ?string $url = null,
        public ?string $errorMessage = null,
    ) {}
}
