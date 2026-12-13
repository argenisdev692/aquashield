<?php

declare(strict_types=1);

namespace Modules\Customers\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Modules\Customers\Data\PropertyFilterData;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\Property;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * The property query vocabulary: one definition of the list filters, the eager
 * loads and the bulk writes for the web, the API and the export.
 *
 * @template TModel of Property
 *
 * @extends Builder<TModel>
 */
final class PropertyBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    private const array SEARCH_COLUMNS = ['address', 'address_2', 'city', 'state', 'zip_code'];

    public function matching(PropertyFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->state !== null) {
            $this->whereRaw('lower('.$this->qualifyColumn('state').') = ?', [mb_strtolower($filters->state)]);
        }

        if ($filters->country !== null) {
            $this->where($this->qualifyColumn('country'), strtoupper($filters->country));
        }

        if ($filters->customer !== null) {
            $this->ofCustomer($filters->customer);
        }

        return $this->search($filters->search)
            ->createdBetween($filters->createdFrom, $filters->createdTo, $filters->timezone)
            ->sortedBy($filters->sort);
    }

    /** One grouped count for the whole page, never one query per row. */
    public function withCustomersCount(): static
    {
        return $this->withCount('customers');
    }

    /** Explicit, qualified columns: the pivot table has its own `id` and `uuid`. */
    public function withCustomers(): static
    {
        return $this->with('customers:customers.id,customers.uuid,customers.first_name,customers.last_name');
    }

    /**
     * A subquery on the indexed foreign key, so the properties need no join. A
     * deleted customer still filters: its history stays reachable.
     */
    public function ofCustomer(string $uuid): static
    {
        $this->whereIn($this->qualifyColumn('id'), Customer::query()
            ->withTrashed()
            ->where('customers.uuid', $uuid)
            ->join('customer_properties', 'customer_properties.customer_id', '=', 'customers.id')
            ->select('customer_properties.property_id'));

        return $this;
    }

    /** Every word must match some column. */
    public function search(?string $term): static
    {
        foreach (preg_split('/\s+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $this->where(static function (Builder $anyColumn) use ($word): void {
                foreach (self::SEARCH_COLUMNS as $column) {
                    $anyColumn->orWhere(static function (Builder $match) use ($column, $word): void {
                        SearchPattern::apply($match, $column, $word);
                    });
                }
            });
        }

        return $this;
    }

    /**
     * `>= from 00:00` and `< to + 1 day`, so `created_at` stays indexable and `to` is inclusive.
     * The days are those of `$timezone`; the bounds are converted to UTC, as the column is stored.
     * The day is added before converting, so a daylight-saving change keeps its real length.
     */
    public function createdBetween(?string $from, ?string $to, ?string $timezone = null): static
    {
        $timezone ??= 'UTC';

        if ($from !== null) {
            $this->where($this->qualifyColumn('created_at'), '>=', Carbon::parse($from, $timezone)->startOfDay()->utc());
        }

        if ($to !== null) {
            $this->where($this->qualifyColumn('created_at'), '<', Carbon::parse($to, $timezone)->startOfDay()->addDay()->utc());
        }

        return $this;
    }

    /**
     * `-` prefix sorts descending. The filter DTO allowlists the column. The
     * uuid breaks ties, so a repeated street never moves between pages.
     */
    public function sortedBy(string $sort): static
    {
        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $this->orderBy($this->qualifyColumn($column), $direction)->orderBy($this->qualifyColumn('uuid'));

        return $this;
    }
}
