<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ScopeSheetLinkData extends Data
{
    public function __construct(
        public string $url,
        public string $expiresAt,
    ) {}
}
