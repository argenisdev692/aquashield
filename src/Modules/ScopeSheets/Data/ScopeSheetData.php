<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Data;

use Closure;
use Modules\ScopeSheets\Enums\PresentationPhotoType;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetPhoto;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A whole scope sheet, as its screen and the API read it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ScopeSheetData extends Data
{
    /**
     * @param list<ScopeSheetPhotoData> $frontHousePhotos
     * @param list<ScopeSheetPhotoData> $houseNumberPhotos
     * @param list<ScopeSheetZoneData> $zones in the order they print
     */
    public function __construct(
        public string $uuid,
        public ?string $description,
        public string $createdBy,
        public ?string $updatedAt,
        public array $frontHousePhotos,
        public array $houseNumberPhotos,
        public array $zones,
        /** When the current PDF was written; null before the first one. */
        public ?string $registeredAt,
        /** False when the sheet changed after its PDF was written. */
        public bool $pdfCurrent,
    ) {}

    /**
     * @param ScopeSheet $sheet with `loadContents()`
     * @param Closure(string): string $url a short-lived link to a stored photo
     */
    public static function fromModel(ScopeSheet $sheet, Closure $url): self
    {
        $photo = static fn (ScopeSheetPhoto $row): ScopeSheetPhotoData => new ScopeSheetPhotoData($row->uuid, $url($row->photo_path));
        $ofType = static fn (PresentationPhotoType $type): array => array_values(
            $sheet->presentationPhotos->where('photo_type', $type)->map($photo)->all(),
        );
        $export = $sheet->export;

        return new self(
            uuid: $sheet->uuid,
            description: $sheet->scope_sheet_description,
            createdBy: trim($sheet->author->first_name.' '.$sheet->author->last_name),
            updatedAt: $sheet->updated_at?->toIso8601String(),
            frontHousePhotos: $ofType(PresentationPhotoType::FrontHouse),
            houseNumberPhotos: $ofType(PresentationPhotoType::HouseNumber),
            zones: array_values($sheet->zones->map(static fn (ScopeSheetZone $area): ScopeSheetZoneData => new ScopeSheetZoneData(
                uuid: $area->uuid,
                zoneName: (string) $area->zone->zone_name,
                position: $area->zone_order,
                notes: $area->zone_notes,
                photos: array_values($area->photos->map($photo)->all()),
            ))->all()),
            registeredAt: $export?->updated_at?->toIso8601String(),
            pdfCurrent: $export !== null && $export->revision === $sheet->revision,
        );
    }
}
