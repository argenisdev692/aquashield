<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Zones\Models\Zone;

/**
 * An affected area of one scope sheet. The same catalogue zone may appear more
 * than once: a house has several bedrooms.
 *
 * @property int $id
 * @property string $uuid
 * @property int $scope_sheet_id
 * @property int $zone_id
 * @property int $zone_order 1-based and gapless within the sheet
 * @property string|null $zone_notes
 * @property-read Zone $zone
 * @property-read Collection<int, ScopeSheetZonePhoto> $photos
 *
 * @mixin \Eloquent
 */
#[Table('scope_sheet_zones')]
#[Fillable(['zone_notes'])]
final class ScopeSheetZone extends Model
{
    use HasUuids;

    public const int MAX_PHOTOS = 12;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * A sheet outlives a catalogue entry that was retired.
     *
     * @return BelongsTo<Zone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class)->withTrashed();
    }

    /** @return HasMany<ScopeSheetZonePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ScopeSheetZonePhoto::class)->orderBy('photo_order')->orderBy('id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scope_sheet_id' => 'integer', 'zone_id' => 'integer', 'zone_order' => 'integer'];
    }
}
