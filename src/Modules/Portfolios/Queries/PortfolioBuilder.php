<?php

declare(strict_types=1);

namespace Modules\Portfolios\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Modules\Portfolios\Data\PortfolioFilterData;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * The portfolio query vocabulary: one definition of the list filters, the eager
 * loads and the bulk writes for the web and the API.
 *
 * @template TModel of Portfolio
 *
 * @extends Builder<TModel>
 */
final class PortfolioBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    private const array SEARCH_COLUMNS = ['title', 'description'];

    public function matching(PortfolioFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->status !== null) {
            $this->where($this->qualifyColumn('status'), $filters->status);
        }

        if ($filters->projectType !== null) {
            $this->inProjectType($filters->projectType);
        }

        $this->createdBetween($filters->createdFrom, $filters->createdTo);

        return $this->search($filters->search)->sortedBy($filters->sort);
    }

    /** The list: the cover image and the image count, never the whole gallery. */
    public function withListRelations(): static
    {
        return $this->with(['projectType:id,uuid,title', 'user:id,uuid,first_name,last_name', 'coverImage'])
            ->withCount('images');
    }

    /** The detail screens: the whole gallery in order. */
    public function withDetailRelations(): static
    {
        return $this->with(['projectType:id,uuid,title', 'user:id,uuid,first_name,last_name', 'images'])
            ->withCount('images');
    }

    /** A subquery on the indexed foreign key, so the rows need no join. */
    public function inProjectType(string $uuid): static
    {
        $this->whereIn(
            $this->qualifyColumn('project_type_id'),
            ProjectType::query()->withTrashed()->where('uuid', $uuid)->select('id'),
        );

        return $this;
    }

    /**
     * Whole days, both ends included, as a half-open range so the created_at
     * index stays usable. Dates are read in the application timezone.
     */
    public function createdBetween(?string $from, ?string $to): static
    {
        $column = $this->qualifyColumn('created_at');

        if ($from !== null) {
            $this->where($column, '>=', Carbon::parse($from)->startOfDay());
        }

        if ($to !== null) {
            $this->where($column, '<', Carbon::parse($to)->addDay()->startOfDay());
        }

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
     * `-` prefix sorts descending. The filter DTO allowlists the column. The
     * uuid breaks ties, so a repeated title never moves between pages.
     */
    public function sortedBy(string $sort): static
    {
        $this->orderBy($this->qualifyColumn(ltrim($sort, '-')), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy($this->qualifyColumn('uuid'));

        return $this;
    }
}
