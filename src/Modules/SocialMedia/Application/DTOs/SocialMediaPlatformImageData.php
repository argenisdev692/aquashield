<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaPlatformImageData extends Data
{
    public function __construct(
        public ?string $path,
        public ?string $url,
        public string $prompt,
    ) {}
}
