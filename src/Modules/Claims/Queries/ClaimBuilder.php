<?php

declare(strict_types=1);

namespace Modules\Claims\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Claims\Data\ClaimFilterData;
use Modules\Claims\Models\Claim;
use Modules\Claims\Support\ClaimAccess;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Infrastructure\Persistence\Concerns\FiltersCreatedBetween;
use Shared\Support\SearchPattern;

/**
 * The claim query vocabulary: one definition of the row scope, the list filters,
 * the eager loads and the bulk writes for the web, the API and the export.
 *
 * @template TModel of Claim
 *
 * @extends Builder<TModel>
 */
final class ClaimBuilder extends Builder
{
    use AuditedBulkSoftDeletes;
    use FiltersCreatedBetween;

    private const array LIST_RELATIONS = [
        'claimStatus:id,uuid,claim_status_name,background_color',
        'typeDamage:id,uuid,type_damage_name',
        'customer:id,uuid,first_name,last_name,email,cell_phone,deleted_at',
        'property:id,uuid,address,address_2,city,state,zip_code',
        'insuranceCompany:id,uuid,insurance_company_name',
        'referrer:id,uuid,first_name,last_name',
    ];

    private const array DETAIL_RELATIONS = [
        ...self::LIST_RELATIONS,
        'publicCompany:id,uuid,public_company_name',
        'mortgageCompany:id,uuid,mortgage_company_name',
        'causesOfLoss:cause_of_losses.id,cause_of_losses.uuid,cause_of_losses.cause_loss_name',
        'alliances.allianceCompany:id,uuid,alliance_company_name',
        'publicAdjusters.adjuster:id,uuid,first_name,last_name',
        'agreements:id,claim_id',
        'property.customers:customers.id,customers.uuid,customers.first_name,customers.last_name,customers.deleted_at',
    ];

    /** Row scope: the actor's own claims, unless they manage all of them. */
    public function visibleTo(User $actor): static
    {
        if (! ClaimAccess::managesAll($actor)) {
            $this->where($this->qualifyColumn('user_id_ref_by'), $actor->id);
        }

        return $this;
    }

    public function matching(ClaimFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        $this->whereRelated('claimStatus', $filters->claimStatus)
            ->whereRelated('typeDamage', $filters->typeDamage)
            ->whereRelated('insuranceCompany', $filters->insuranceCompany);

        if ($filters->dateOfLossFrom !== null) {
            $this->whereDate($this->qualifyColumn('date_of_loss'), '>=', $filters->dateOfLossFrom);
        }

        if ($filters->dateOfLossTo !== null) {
            $this->whereDate($this->qualifyColumn('date_of_loss'), '<=', $filters->dateOfLossTo);
        }

        return $this->search($filters->search)
            ->createdBetween($filters->createdFrom, $filters->createdTo, $filters->timezone)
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

    /** Every word must match a claim number, the claimant's name or the address. */
    public function search(?string $term): static
    {
        foreach (preg_split('/\s+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $this->where(static function (Builder $any) use ($word): void {
                self::orMatch($any, ['claim_internal_id', 'claim_number', 'policy_number'], $word);
                $any->orWhereHas('customer', static fn (Builder $customer) => $customer->where(
                    static fn (Builder $name) => self::orMatch($name, ['first_name', 'last_name'], $word),
                ));
                $any->orWhereHas('property', static fn (Builder $property) => $property->where(
                    static fn (Builder $address) => self::orMatch($address, ['address', 'city', 'zip_code'], $word),
                ));
            });
        }

        return $this;
    }

    /** `-` prefix sorts descending. The filter DTO allowlists the column. */
    public function sortedBy(string $sort): static
    {
        $this->orderBy($this->qualifyColumn(ltrim($sort, '-')), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy($this->qualifyColumn('uuid'));

        return $this;
    }

    private function whereRelated(string $relation, ?string $uuid): static
    {
        if ($uuid !== null) {
            $this->whereHas($relation, static fn (Builder $related) => $related->where('uuid', $uuid));
        }

        return $this;
    }

    /**
     * @param Builder<*> $query
     * @param list<string> $columns
     */
    private static function orMatch(Builder $query, array $columns, string $word): void
    {
        foreach ($columns as $column) {
            $query->orWhere(static function (Builder $match) use ($column, $word): void {
                SearchPattern::apply($match, $column, $word);
            });
        }
    }
}
