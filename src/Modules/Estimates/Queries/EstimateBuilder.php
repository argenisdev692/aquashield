<?php

declare(strict_types=1);

namespace Modules\Estimates\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Claims\Models\Claim;
use Modules\Claims\Queries\ClaimBuilder;
use Modules\Estimates\Data\EstimateFilterData;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Infrastructure\Persistence\Concerns\FiltersCreatedBetween;

/**
 * The estimate query vocabulary: row scope, list filters, eager loads and bulk
 * writes, for the list, the export and the bulk routes.
 *
 * @template TModel of Estimate
 *
 * @extends Builder<TModel>
 */
final class EstimateBuilder extends Builder
{
    use AuditedBulkSoftDeletes;
    use FiltersCreatedBetween;

    private const array LIST_RELATIONS = [
        'claim:id,uuid,claim_internal_id,claim_number,policy_number,date_of_loss,customer_id,property_id,insurance_company_id',
        'claim.customer:id,uuid,first_name,last_name,deleted_at',
        'claim.property:id,uuid,address,address_2,city,state,zip_code',
        'parent:id,uuid,sequence',
        'creator:id,uuid,first_name,last_name',
    ];

    private const array DETAIL_RELATIONS = [
        ...self::LIST_RELATIONS,
        'claim.insuranceCompany:id,uuid,insurance_company_name',
        'decider:id,uuid,first_name,last_name',
        'items',
        'items.product:id,uuid',
    ];

    /**
     * Estimates of live claims the actor reaches. The rule itself is the claim's
     * (`ClaimBuilder::visibleTo`), so it is defined once.
     */
    public function visibleTo(User $actor): static
    {
        return $this->whereHas('claim', static function (Builder $claim) use ($actor): void {
            /** @var ClaimBuilder<Claim> $claim */
            $claim->visibleTo($actor);
        });
    }

    /** What may still be deleted: nothing the other side was sent or agreed to. */
    public function deletable(): static
    {
        return $this->whereIn($this->qualifyColumn('status'), [EstimateStatus::Draft, EstimateStatus::Rejected]);
    }

    public function matching(EstimateFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->status !== null) {
            $this->where($this->qualifyColumn('status'), $filters->status);
        }

        if ($filters->type !== null) {
            $this->where($this->qualifyColumn('type'), $filters->type);
        }

        if ($filters->claim !== null) {
            $this->whereHas('claim', static fn (Builder $claim) => $claim->where('uuid', $filters->claim));
        }

        // Searching an estimate is searching its claim: number, claimant or address.
        if (trim((string) $filters->search) !== '') {
            $this->whereHas('claim', static function (Builder $claim) use ($filters): void {
                /** @var ClaimBuilder<Claim> $claim */
                $claim->search($filters->search);
            });
        }

        return $this->createdBetween($filters->createdFrom, $filters->createdTo, $filters->timezone)
            ->sortedBy($filters->sort);
    }

    public function withListRelations(): static
    {
        return $this->with(self::LIST_RELATIONS);
    }

    public function withDetailRelations(): static
    {
        return $this->with(self::DETAIL_RELATIONS);
    }

    /** `-` prefix sorts descending. The filter DTO allowlists the column. */
    public function sortedBy(string $sort): static
    {
        $column = ltrim($sort, '-');

        $this->orderBy($this->qualifyColumn($column === 'total' ? 'total_minor' : $column), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy($this->qualifyColumn('uuid'));

        return $this;
    }
}
