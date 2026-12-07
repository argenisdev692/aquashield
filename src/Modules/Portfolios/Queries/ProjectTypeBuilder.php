<?php

declare(strict_types=1);

namespace Modules\Portfolios\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Portfolios\Data\ProjectTypeFilterData;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * The project type query vocabulary: one definition of the list filters, the
 * eager loads and the bulk writes for the web and the API.
 *
 * @template TModel of ProjectType
 *
 * @extends Builder<TModel>
 */
final class ProjectTypeBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    private const array SEARCH_COLUMNS = ['title', 'description'];

    public function matching(ProjectTypeFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->serviceCategory !== null) {
            $this->inServiceCategory($filters->serviceCategory);
        }

        return $this->search($filters->search)->sortedBy($filters->sort);
    }

    /** One query per relation for the whole page, never one per row. */
    public function withListRelations(): static
    {
        return $this->with(['serviceCategory:id,uuid,category', 'user:id,uuid,first_name,last_name']);
    }

    /** A subquery on the indexed foreign key, so the rows need no join. */
    public function inServiceCategory(string $uuid): static
    {
        $this->whereIn(
            $this->qualifyColumn('service_category_id'),
            ServiceCategory::query()->withTrashed()->where('uuid', $uuid)->select('id'),
        );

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
        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $this->orderBy(
            $column === 'service_category'
                ? ServiceCategory::query()
                    ->withTrashed()
                    ->select('category')
                    ->whereColumn('service_categories.id', 'project_types.service_category_id')
                : $column,
            $direction,
        )->orderBy('uuid');

        return $this;
    }
}
