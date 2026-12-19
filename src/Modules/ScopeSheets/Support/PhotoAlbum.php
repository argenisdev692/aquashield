<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use Modules\ScopeSheets\Enums\PresentationPhotoType;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetPhoto;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Modules\ScopeSheets\Models\ScopeSheetZonePhoto;

/**
 * One ordered set of photos on a sheet: the property's photos of one type, or
 * the photos of one area. Adding, removing and reordering are the same for both.
 */
final readonly class PhotoAlbum
{
    private function __construct(
        public ?PresentationPhotoType $type,
        public ?string $zoneUuid,
    ) {}

    public static function presentation(PresentationPhotoType $type): self
    {
        return new self($type, null);
    }

    public static function zone(string $zoneUuid): self
    {
        return new self(null, $zoneUuid);
    }

    /**
     * Its photos, in order. 404 for an area that is not on this sheet.
     *
     * @return HasMany<covariant ScopeSheetPhoto, covariant Model>
     */
    public function photos(ScopeSheet $sheet): HasMany
    {
        if ($this->type !== null) {
            return $sheet->presentationPhotos()->where('photo_type', $this->type->value);
        }

        return $this->findZone($sheet)->photos();
    }

    /**
     * Refuses photos the album has no place for.
     *
     * @throws ValidationException
     */
    public function assertRoomFor(ScopeSheet $sheet, int $adding): void
    {
        $max = $this->type?->max() ?? ScopeSheetZone::MAX_PHOTOS;
        $room = $max - $this->photos($sheet)->count();
        $message = "This section holds at most {$max} ".($max === 1 ? 'photo' : 'photos').'.';

        if ($this->type === null) {
            $total = ScopeSheetZonePhoto::query()
                ->whereIn('scope_sheet_zone_id', $sheet->zones()->select('id'))
                ->count();

            if (ScopeSheet::MAX_ZONE_PHOTOS - $total < min($room, $adding)) {
                $room = ScopeSheet::MAX_ZONE_PHOTOS - $total;
                $message = 'A scope sheet holds at most '.ScopeSheet::MAX_ZONE_PHOTOS.' area photos.';
            }
        }

        if ($adding > $room) {
            throw ValidationException::withMessages(['photos' => $message]);
        }
    }

    private function findZone(ScopeSheet $sheet): ScopeSheetZone
    {
        return $sheet->zones()->where('uuid', $this->zoneUuid)->firstOrFail();
    }
}
