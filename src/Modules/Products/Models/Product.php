<?php

declare(strict_types=1);

namespace Modules\Products\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Products\Queries\ProductBuilder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One line of the price list. Names repeat, so only the uuid identifies it.
 *
 * @property int $id
 * @property string $uuid
 * @property int $product_category_id
 * @property string $product_name
 * @property string|null $product_description
 * @property string|null $price decimal(10,2) as a string, never a float
 * @property string|null $unit
 * @property string|null $order_position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CategoryProduct $category
 *
 * @mixin \Eloquent
 */
#[Table('products')]
#[Fillable(['product_name', 'product_description', 'price', 'unit', 'order_position'])]
#[UseEloquentBuilder(ProductBuilder::class)]
final class Product extends Model
{
    /** @use HasBuilder<ProductBuilder<Product>> */
    use HasBuilder;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    use HasUuids, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $hidden = ['id', 'product_category_id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * A product keeps naming its category even if that category was deleted.
     *
     * @return BelongsTo<CategoryProduct, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CategoryProduct::class, 'product_category_id')->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // The category is server-assigned, so it is not fillable but is audited.
            ->logOnly([...$this->getFillable(), 'product_category_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('product');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'product_category_id' => 'integer',
            'price' => 'decimal:2',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
