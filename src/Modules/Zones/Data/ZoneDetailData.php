<?php

declare(strict_types=1);

namespace Modules\Zones\Data;

use Modules\Zones\Models\Zone;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `zone` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ZoneDetailData extends Data
{
    public function __construct(public ZoneData $data) {}

    public static function fromModel(Zone $zone): self
    {
        return new self(ZoneData::fromModel($zone));
    }
}
