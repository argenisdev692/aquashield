<?php

declare(strict_types=1);

namespace Modules\Claims\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimDocumentLinkData extends Data
{
    public function __construct(
        public string $url,
        public string $expiresAt,
    ) {}
}
