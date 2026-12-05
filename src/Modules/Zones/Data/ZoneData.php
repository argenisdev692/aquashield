<?php

declare(strict_types=1);

namespace Modules\Zones\Data;

use Modules\Zones\Enums\ZoneType;
use Modules\Zones\Models\Zone;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ZoneData extends Data
{
    public function __construct(
        public string $uuid,
        public string $zoneName,
        public ZoneType $zoneType,
        public ?string $code,
        public ?string $description,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(Zone $zone): self
    {
        $author = $zone->relationLoaded('user') ? $zone->user : null;

        return new self(
            uuid: $zone->uuid,
            zoneName: $zone->zone_name,
            zoneType: $zone->zone_type,
            code: $zone->code,
            description: $zone->description,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $zone->created_at?->toIso8601String(),
            updatedAt: $zone->updated_at?->toIso8601String(),
            deletedAt: $zone->deleted_at?->toIso8601String(),
        );
    }
}
