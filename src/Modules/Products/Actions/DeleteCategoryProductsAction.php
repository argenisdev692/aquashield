<?php

declare(strict_types=1);

namespace Modules\Products\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Products\Models\CategoryProduct;

/**
 * Soft deletes categories that hold no active product; one that does refuses the
 * whole request. The categories stay locked until the commit, so no product can
 * be saved or restored into one between the check and the delete.
 */
final readonly class DeleteCategoryProductsAction
{
    /**
     * @param array<int, string> $uuids
     * @return int categories deleted; unknown and already deleted ids are skipped
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            // Key order, so two overlapping requests queue instead of deadlocking.
            $ids = CategoryProduct::query()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            // Read after the lock: a save that held a category has committed.
            $inUse = CategoryProduct::query()
                ->whereKey($ids->all())
                ->whereHas('products')
                ->withCount('products')
                ->orderBy('category_product_name')
                ->get();

            if ($inUse->isNotEmpty()) {
                $names = $inUse
                    ->map(static fn (CategoryProduct $category): string => $category->category_product_name.' ('.$category->products_count.')')
                    ->implode(', ');

                throw ValidationException::withMessages([
                    'uuids' => "Move or delete the products first. Still in use: {$names}.",
                ]);
            }

            return CategoryProduct::query()->deleteEach($uuids);
        }, attempts: 3);
    }
}
