<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class SuggestPostTopicsData extends Data
{
    public function __construct(
        public string $categoryUuid,
        public ?string $topic = null,
        public ?string $provider = null,
    ) {}
}
