<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A signed download link and when it stops working. */
#[MapOutputName(SnakeCaseMapper::class)]
final class EsxFileLinkData extends Data
{
    public function __construct(
        public string $url,
        public string $expiresAt,
    ) {}
}
