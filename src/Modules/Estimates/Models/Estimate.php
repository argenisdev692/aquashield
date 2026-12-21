<?php

declare(strict_types=1);

namespace Modules\Estimates\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\EstimateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Enums\EstimateType;
use Modules\Estimates\Queries\EstimateBuilder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A priced estimate of a claim, or a supplement to an approved one. Only a draft
 * changes; `Support\EstimateWriter` is the one place its figures are written.
 *
 * @property int $id
 * @property string $uuid
 * @property int $claim_id
 * @property int|null $parent_estimate_id the approved estimate this one supplements
 * @property int $sequence its number within the claim
 * @property EstimateType $type
 * @property EstimateStatus $status
 * @property int|null $scope_sheet_revision the scope sheet as it stood when this was opened
 * @property int $overhead_bps
 * @property int $profit_bps
 * @property int $tax_bps
 * @property int $subtotal_minor
 * @property int $overhead_minor
 * @property int $profit_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property int $depreciation_minor
 * @property int $deductible_minor
 * @property string|null $notes
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $decided_at
 * @property int|null $decided_by
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Claim|null $claim null once the claim is deleted
 * @property-read Estimate|null $parent
 * @property-read Collection<int, Estimate> $supplements
 * @property-read Collection<int, EstimateItem> $items
 * @property-read User $creator
 * @property-read User|null $decider
 *
 * @mixin \Eloquent
 */
#[Table('estimates')]
#[Fillable(['notes'])]
#[UseEloquentBuilder(EstimateBuilder::class)]
final class Estimate extends Model
{
    /** @use HasBuilder<EstimateBuilder<Estimate>> */
    use HasBuilder;

    /** @use HasFactory<EstimateFactory> */
    use HasFactory;

    use HasUuids, LogsActivity, SoftDeletes;

    /** What one PDF can print inside a request. */
    public const int MAX_ITEMS = 300;

    /**
     * Characters of line descriptions one estimate may hold. dompdf's cost grows with them
     * (measured 2026-12-20, 300 lines: 30,000 characters 1.9 s and 150 MB, 600,000 characters
     * 17.8 s and 610 MB), so this keeps the single PDF inside a request.
     */
    public const int MAX_DESCRIPTION_CHARS = 100_000;

    /** @var array<string, int|string> mirrors the column defaults */
    protected $attributes = [
        'status' => 'draft',
        'overhead_bps' => 0,
        'profit_bps' => 0,
        'tax_bps' => 0,
        'deductible_minor' => 0,
    ];

    protected static function newFactory(): EstimateFactory
    {
        return EstimateFactory::new();
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Claim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_estimate_id')->withTrashed();
    }

    /** @return HasMany<self, $this> */
    public function supplements(): HasMany
    {
        return $this->hasMany(self::class, 'parent_estimate_id')->orderBy('sequence');
    }

    /** @return HasMany<EstimateItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** Free text stays out: it describes a client's home. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'claim_id', 'parent_estimate_id', 'sequence', 'type', 'status', 'overhead_bps',
                'profit_bps', 'tax_bps', 'total_minor', 'depreciation_minor', 'deductible_minor', 'decided_by',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('estimate');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'claim_id' => 'integer',
            'parent_estimate_id' => 'integer',
            'sequence' => 'integer',
            'type' => EstimateType::class,
            'status' => EstimateStatus::class,
            'scope_sheet_revision' => 'integer',
            'overhead_bps' => 'integer',
            'profit_bps' => 'integer',
            'tax_bps' => 'integer',
            'subtotal_minor' => 'integer',
            'overhead_minor' => 'integer',
            'profit_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'depreciation_minor' => 'integer',
            'deductible_minor' => 'integer',
            'sent_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'decided_by' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
