<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One affected area of a sheet. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ScopeSheetZoneData extends Data
{
    /** @param list<ScopeSheetPhotoData> $photos */
    public function __construct(
        public string $uuid,
        public string $zoneName,
        public int $position,
        public ?string $notes,
        public array $photos,
    ) {}
}
