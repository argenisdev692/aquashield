<?php

declare(strict_types=1);

namespace Modules\Customers\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Modules\Customers\Data\CustomerFilterData;
use Modules\Customers\Models\Customer;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * The customer query vocabulary: one definition of the list filters, the eager
 * loads and the bulk writes for the web, the API and the export.
 *
 * @template TModel of Customer
 *
 * @extends Builder<TModel>
 */
final class CustomerBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    private const array SEARCH_COLUMNS = ['first_name', 'last_name', 'email', 'occupation'];

    private const array NAME_COLUMNS = ['first_name', 'last_name'];

    private const array PHONE_COLUMNS = ['cell_phone', 'home_phone'];

    public function matching(CustomerFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        return $this->search($filters->search)
            ->createdBetween($filters->createdFrom, $filters->createdTo, $filters->timezone)
            ->sortedBy($filters->sort);
    }

    /** One grouped count for the whole page, never one query per row. */
    public function withPropertiesCount(): static
    {
        return $this->withCount('properties');
    }

    /** Explicit, qualified columns: the pivot table has its own `id` and `uuid`. */
    public function withProperties(): static
    {
        return $this->with('properties:properties.id,properties.uuid,properties.address,properties.address_2,properties.city,properties.state,properties.zip_code');
    }

    /**
     * Every word must match some column. "(713) 555-1234" finds "+17135551234":
     * each word is a phone fragment, and the stored number holds both in order.
     */
    public function search(?string $term): static
    {
        return $this->searchWords($term, self::SEARCH_COLUMNS, withPhones: true);
    }

    /**
     * The name-only search of a picker for someone who may not read contact
     * data: it never matches the e-mail, the occupation or a phone, so the
     * result cannot be used to probe them.
     */
    public function searchName(?string $term): static
    {
        return $this->searchWords($term, self::NAME_COLUMNS, withPhones: false);
    }

    /**
     * @param list<string> $columns
     */
    private function searchWords(?string $term, array $columns, bool $withPhones): static
    {
        foreach (preg_split('/\s+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            // A word made only of digits and phone punctuation also matches the stored E.164 phone.
            $digits = $withPhones && preg_match('/^\+?[\d()\-.]+$/', $word) === 1 ? (string) preg_replace('/\D+/', '', $word) : '';

            $this->where(static function (Builder $anyColumn) use ($word, $digits, $columns): void {
                foreach ($columns as $column) {
                    $anyColumn->orWhere(static function (Builder $match) use ($column, $word): void {
                        SearchPattern::apply($match, $column, $word);
                    });
                }

                if ($digits !== '') {
                    foreach (self::PHONE_COLUMNS as $column) {
                        $anyColumn->orWhere(static function (Builder $match) use ($column, $digits): void {
                            SearchPattern::apply($match, $column, $digits);
                        });
                    }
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
     * uuid breaks ties, so a repeated name never moves between pages.
     */
    public function sortedBy(string $sort): static
    {
        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $this->orderBy($this->qualifyColumn($column), $direction)->orderBy($this->qualifyColumn('uuid'));

        return $this;
    }
}
