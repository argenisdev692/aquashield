<?php

declare(strict_types=1);

namespace Modules\Products\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;

/**
 * The only restore path of web and API: a product never returns to a deleted
 * category. One that would refuses the whole request.
 */
final readonly class RestoreProductsAction
{
    /**
     * @param array<int, string> $uuids
     * @return int products restored; unknown and active ids are skipped
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            // Product first, then category: the order SaveProductAction locks in.
            $categoryIds = Product::query()
                ->onlyTrashed()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('product_category_id')
                ->unique();

            // The default scope hides deleted categories, so a missing row is one.
            $active = CategoryProduct::query()
                ->whereKey($categoryIds->values()->all())
                ->orderBy('id')
                ->sharedLock()
                ->pluck('id');

            if ($active->count() !== $categoryIds->count()) {
                throw ValidationException::withMessages([
                    'uuids' => 'Restore the category first: a product cannot return to a deleted category.',
                ]);
            }

            return Product::query()->restoreEach($uuids);
        }, attempts: 3);
    }
}
