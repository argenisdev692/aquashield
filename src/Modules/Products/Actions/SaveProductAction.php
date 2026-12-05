<?php

declare(strict_types=1);

namespace Modules\Products\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;

/**
 * Creates or updates a product. The category is checked and held until the
 * commit, and the product and its audit entry are written together (this relies
 * on the activity log buffer staying off).
 */
final readonly class SaveProductAction
{
    /**
     * @param array<string, mixed> $attributes validated input; `category_uuid` is
     *                                         required when creating
     * @param string|null $uuid the product to update, null to create one
     */
    public function execute(array $attributes, ?string $uuid = null): Product
    {
        // The model is built inside the closure: a deadlock retry must not reuse
        // one that already believes it was written.
        return DB::transaction(static function () use ($attributes, $uuid): Product {
            $product = $uuid === null
                ? new Product
                : Product::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

            if (array_key_exists('category_uuid', $attributes)) {
                $category = CategoryProduct::query()
                    ->where('uuid', $attributes['category_uuid'])
                    ->sharedLock()
                    ->first(['id']);

                if ($category === null) {
                    throw ValidationException::withMessages(['category_uuid' => 'This category is not available.']);
                }

                $product->product_category_id = $category->id;
            }

            // `category_uuid` is not a column: it was translated above.
            unset($attributes['category_uuid']);
            $product->fill($attributes)->save();

            return $product;
        }, attempts: 3);
    }
}
