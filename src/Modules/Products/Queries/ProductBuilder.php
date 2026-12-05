<?php

declare(strict_types=1);

namespace Modules\Products\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Products\Data\ProductFilterData;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * The product query vocabulary: one definition of the list filters, the eager
 * load and the bulk writes for the web and the API.
 *
 * @template TModel of Product
 *
 * @extends Builder<TModel>
 */
final class ProductBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    private const array SEARCH_COLUMNS = ['product_name', 'product_description', 'unit'];

    public function matching(ProductFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->category !== null) {
            $this->inCategory($filters->category);
        }

        return $this->search($filters->search)->sortedBy($filters->sort);
    }

    /** One query for the categories of the whole page, never one per row. */
    public function withCategory(): static
    {
        return $this->with('category:id,uuid,category_product_name');
    }

    /** A subquery on the indexed foreign key, so the products need no join. */
    public function inCategory(string $uuid): static
    {
        $this->whereIn(
            $this->qualifyColumn('product_category_id'),
            CategoryProduct::query()->withTrashed()->where('uuid', $uuid)->select('id'),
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
     * uuid breaks ties, so a repeated name never moves between pages.
     */
    public function sortedBy(string $sort): static
    {
        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $this->orderBy(
            $column === 'category'
                ? CategoryProduct::query()
                    ->withTrashed()
                    ->select('category_product_name')
                    ->whereColumn('category_products.id', 'products.product_category_id')
                : $column,
            $direction,
        )->orderBy('uuid');

        return $this;
    }
}
