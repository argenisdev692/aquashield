<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The scope sheet of one claim: the root of its photos, areas and PDF. Every
 * change goes through `Support\ScopeSheetWorkspace`, which locks this row and
 * raises `revision`.
 *
 * @property int $id
 * @property string $uuid
 * @property int $claim_id
 * @property string|null $scope_sheet_description
 * @property int $generated_by who started it, and signs the PDF
 * @property int $revision
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $author
 * @property-read Collection<int, ScopeSheetPresentation> $presentationPhotos
 * @property-read Collection<int, ScopeSheetZone> $zones
 * @property-read ScopeSheetExport|null $export
 *
 * @mixin \Eloquent
 */
#[Table('scope_sheets')]
#[Fillable(['scope_sheet_description'])]
final class ScopeSheet extends Model
{
    use HasUuids, LogsActivity;

    public const int MAX_ZONES = 20;

    /** Across all areas: what one PDF can hold in memory. */
    public const int MAX_ZONE_PHOTOS = 120;

    public const int MAX_UPLOAD_BATCH = 10;

    /** @var array<string, int> mirrors the column default */
    protected $attributes = ['revision' => 1];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by')->withTrashed();
    }

    /** @return HasMany<ScopeSheetPresentation, $this> */
    public function presentationPhotos(): HasMany
    {
        // Front of the house first, then the house number, as the PDF prints them.
        return $this->hasMany(ScopeSheetPresentation::class)->orderBy('photo_type')->orderBy('photo_order')->orderBy('id');
    }

    /** @return HasMany<ScopeSheetZone, $this> */
    public function zones(): HasMany
    {
        return $this->hasMany(ScopeSheetZone::class)->orderBy('zone_order')->orderBy('id');
    }

    /** @return HasOne<ScopeSheetExport, $this> */
    public function export(): HasOne
    {
        return $this->hasOne(ScopeSheetExport::class);
    }

    /** What the screen, the claim file and the PDF read, without an N+1. */
    public function loadContents(): self
    {
        return $this->load(['author:id,first_name,last_name,deleted_at', 'presentationPhotos', 'zones.zone', 'zones.photos', 'export']);
    }

    /** The description is free text about a client's home, so it stays out. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['claim_id', 'generated_by', 'revision'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('scope_sheet');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'claim_id' => 'integer',
            'generated_by' => 'integer',
            'revision' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
