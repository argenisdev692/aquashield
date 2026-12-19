<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Data;

use Modules\ScopeSheets\Enums\PresentationPhotoType;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Shared\Domain\ValueObjects\ClaimHeading;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The claim a sheet belongs to and the limits the screen shows. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ScopeSheetPageData extends Data
{
    public function __construct(
        public string $claimUuid,
        public string $claimReference,
        public string $claimantName,
        public string $address,
        public int $maxFrontHousePhotos,
        public int $maxHouseNumberPhotos,
        public int $maxZones,
        public int $maxZonePhotos,
        public int $maxTotalZonePhotos,
        public int $maxUploadBatch,
    ) {}

    public static function forClaim(ClaimHeading $claim): self
    {
        return new self(
            claimUuid: $claim->uuid,
            claimReference: $claim->reference,
            claimantName: $claim->claimantName,
            address: $claim->address,
            maxFrontHousePhotos: PresentationPhotoType::FrontHouse->max(),
            maxHouseNumberPhotos: PresentationPhotoType::HouseNumber->max(),
            maxZones: ScopeSheet::MAX_ZONES,
            maxZonePhotos: ScopeSheetZone::MAX_PHOTOS,
            maxTotalZonePhotos: ScopeSheet::MAX_ZONE_PHOTOS,
            maxUploadBatch: ScopeSheet::MAX_UPLOAD_BATCH,
        );
    }
}
