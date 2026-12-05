<?php

declare(strict_types=1);

namespace Modules\Products\Models;

use Database\Factories\CategoryProductFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Shared\Application\DTOs\SelectOptionData;

/**
 * The category a product is listed under. Read only here: the rows come from
 * `CategoryProductSeeder`.
 *
 * @property int $id
 * @property string $uuid
 * @property string $category_product_name
 * @property Carbon|null $deleted_at
 *
 * @mixin \Eloquent
 */
#[Table('category_products')]
final class CategoryProduct extends Model
{
    /** @use HasFactory<CategoryProductFactory> */
    use HasFactory;

    use HasUuids, SoftDeletes;

    /** @var list<string> */
    protected $hidden = ['id'];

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

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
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
