<?php

declare(strict_types=1);

namespace Modules\Estimates\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Products\Models\Product;

/**
 * One line, with its own copy of the text and price, so a later change of the
 * price list never rewrites an estimate. Lines are replaced as a set by
 * `Support\EstimateWriter`; none is mass assigned.
 *
 * @property int $id
 * @property string $uuid
 * @property int $estimate_id
 * @property int|null $product_id
 * @property int $position
 * @property string|null $section
 * @property string $name
 * @property string|null $description
 * @property string $unit
 * @property string $quantity decimal(12,2) as a string, never a float
 * @property int $unit_price_minor
 * @property int $amount_minor
 * @property int $depreciation_minor
 * @property bool $taxable
 * @property-read Estimate $estimate
 * @property-read Product|null $product
 *
 * @mixin \Eloquent
 */
#[Table('estimate_items')]
#[Fillable([])]
final class EstimateItem extends Model
{
    use HasUuids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Estimate, $this> */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class)->withTrashed();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estimate_id' => 'integer',
            'product_id' => 'integer',
            'position' => 'integer',
            'quantity' => 'decimal:2',
            'unit_price_minor' => 'integer',
            'amount_minor' => 'integer',
            'depreciation_minor' => 'integer',
            'taxable' => 'boolean',
        ];
    }
}
