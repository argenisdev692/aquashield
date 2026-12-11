<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A time-limited signed link to the private file. */
#[MapOutputName(SnakeCaseMapper::class)]
final class DocumentTemplateLinkData extends Data
{
    public function __construct(
        public string $url,
        public string $expiresAt,
    ) {}
}
