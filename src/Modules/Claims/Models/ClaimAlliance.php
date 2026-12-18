<?php

declare(strict_types=1);

namespace Modules\Claims\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An alliance company assigned to a claim.
 *
 * @property int $id
 * @property string $uuid
 * @property int $claim_id
 * @property int $alliance_company_id
 * @property CarbonImmutable $assignment_date
 * @property-read AllianceCompany $allianceCompany
 *
 * @mixin \Eloquent
 */
#[Table('claim_alliances')]
#[Fillable(['alliance_company_id', 'assignment_date'])]
final class ClaimAlliance extends Model
{
    use HasUuids, LogsActivity;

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

    /** @return BelongsTo<AllianceCompany, $this> */
    public function allianceCompany(): BelongsTo
    {
        return $this->belongsTo(AllianceCompany::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['claim_id', 'alliance_company_id', 'assignment_date'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('claim_alliance');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['claim_id' => 'integer', 'alliance_company_id' => 'integer', 'assignment_date' => 'immutable_date'];
    }
}
