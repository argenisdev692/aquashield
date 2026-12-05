<?php

declare(strict_types=1);

namespace Modules\Products\Models;

use Database\Factories\CategoryProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * The category a product is listed under: a catalogue with a unique name.
 * Delete it only through `DeleteCategoryProductsAction`, which protects its
 * products.
 *
 * @property string $category_product_name
 * @property-read int|null $products_count
 *
 * @mixin \Eloquent
 */
#[Table('category_products')]
#[Fillable(['category_product_name'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class CategoryProduct extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<CategoryProduct>> */
    use HasBuilder;

    /** @use HasFactory<CategoryProductFactory> */
    use HasFactory;

    public static function nameColumn(): string
    {
        return 'category_product_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['category_product_name'];
    }

    /**
     * Active categories for the product form and the list filter.
     *
     * @return list<SelectOptionData>
     */
    public static function options(): array
    {
        return array_values(self::query()
            ->orderBy('category_product_name')
            ->get(['uuid', 'category_product_name'])
            ->map(static fn (self $category): SelectOptionData => new SelectOptionData(
                $category->uuid,
                $category->category_product_name,
            ))
            ->all());
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'product_category_id');
    }

    protected static function newFactory(): CategoryProductFactory
    {
        return CategoryProductFactory::new();
    }
}
