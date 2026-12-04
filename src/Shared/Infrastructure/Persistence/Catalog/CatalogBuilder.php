<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Persistence\Catalog;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Shared\Application\DTOs\CatalogAvailabilityData;
use Shared\Application\DTOs\CatalogFilterData;
use Shared\Domain\Services\UsPhoneNormalizer;
use Shared\Support\SearchPattern;

/**
 * The query vocabulary of every reference catalogue, so a filter, an eager load
 * or an audited bulk write has one definition.
 *
 * @template TModel of CatalogModel
 *
 * @extends Builder<TModel>
 */
final class CatalogBuilder extends Builder
{
    /** Shorter digit runs are as likely to be a street number as a phone. */
    private const int PHONE_SEARCH_MIN_DIGITS = 7;

    public function matching(CatalogFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        return $this->search($filters->search)->sortedBy($filters->sort);
    }

    /** One extra query per relation for the whole page, never one per row. */
    public function withListRelations(): static
    {
        return $this->with($this->model::listRelations());
    }

    /**
     * Every word must match some column. A formatted phone number is matched by
     * its digits, because phone columns store E.164.
     */
    public function search(?string $term): static
    {
        $term = trim((string) $term);
        $columns = $this->model::searchColumns();
        $digits = (string) preg_replace('/\D+/', '', $term);

        if (
            in_array('phone', $columns, true)
            && strlen($digits) >= self::PHONE_SEARCH_MIN_DIGITS
            && preg_match('/^[\d\s().+-]+$/', $term) === 1
        ) {
            SearchPattern::apply($this, 'phone', $digits);

            return $this;
        }

        foreach (preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $this->where(static function (Builder $anyColumn) use ($columns, $word): void {
                foreach ($columns as $column) {
                    $anyColumn->orWhere(static function (Builder $match) use ($column, $word): void {
                        SearchPattern::apply($match, $column, $word);
                    });
                }
            });
        }

        return $this;
    }

    /** `-` prefix sorts descending. The filter DTO allowlists the column. */
    public function sortedBy(string $sort): static
    {
        $this->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('uuid');

        return $this;
    }

    /** Case-insensitive exact match on the catalogue name. */
    public function whereNameEquals(string $name): static
    {
        $column = $this->getQuery()->getGrammar()->wrap($this->model::nameColumn());

        $this->whereRaw('lower('.$column.') = ?', [mb_strtolower($name)]);

        return $this;
    }

    /**
     * A hint for the form while typing; the FormRequest and the unique index
     * stay authoritative. A taken name stops the save. A shared phone only
     * warns, because companies of one group share claim lines.
     *
     * @param 'name'|'phone' $field
     */
    public function availability(string $field, string $value, ?string $ignoreUuid = null): CatalogAvailabilityData
    {
        $query = clone $this;

        if ($ignoreUuid !== null) {
            $query->where('uuid', '!=', $ignoreUuid);
        }

        if ($field === 'name') {
            // Deleted records still hold their name.
            $taken = $query->withoutGlobalScope(SoftDeletingScope::class)
                ->whereNameEquals(Str::squish($value))
                ->exists();

            return $taken
                ? new CatalogAvailabilityData(false, true, 'This name is already in use.')
                : new CatalogAvailabilityData(true, false, 'Name is available.');
        }

        if (! in_array('phone', $this->model->getFillable(), true)) {
            throw ValidationException::withMessages(['field' => 'This catalogue has no phone.']);
        }

        $other = $query->where('phone', UsPhoneNormalizer::normalize($value))
            ->orderBy($this->model::nameColumn())
            ->first();

        return $other === null
            ? new CatalogAvailabilityData(true, false, 'No other record uses this phone.')
            : new CatalogAvailabilityData(
                false,
                false,
                'Also used by '.$other->getAttribute($this->model::nameColumn()).'. You can still save.',
            );
    }

    /**
     * Soft delete one by one, so each row leaves its own audit entry.
     *
     * @param array<int, string> $uuids
     * @return int rows deleted; unknown and already deleted ids are skipped
     */
    public function deleteEach(array $uuids): int
    {
        return $this->changeEach($uuids, static fn (CatalogModel $row): bool => (bool) $row->delete());
    }

    /**
     * @param array<int, string> $uuids
     * @return int rows restored; unknown and active ids are skipped
     */
    public function restoreEach(array $uuids): int
    {
        $trashed = (clone $this)
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNotNull($this->qualifyColumn('deleted_at'));

        return $trashed->changeEach($uuids, static fn (CatalogModel $row): bool => (bool) $row->restore());
    }

    /**
     * @param array<int, string> $uuids
     * @param Closure(CatalogModel): bool $change
     */
    private function changeEach(array $uuids, Closure $change): int
    {
        return $this->model->getConnection()->transaction(function () use ($uuids, $change): int {
            // Cloned so a deadlock retry does not stack the constraints twice.
            return (clone $this)
                ->whereIn('uuid', $uuids)
                ->orderBy($this->model->getKeyName())
                ->lockForUpdate()
                ->get()
                ->filter($change)
                ->count();
        }, attempts: 3);
    }
}
