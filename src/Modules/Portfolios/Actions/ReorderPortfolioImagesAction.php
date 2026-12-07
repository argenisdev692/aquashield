<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Models\Portfolio;

/**
 * Puts the whole gallery in a new order. The request must name every image once:
 * a partial list would leave positions that collide.
 */
final readonly class ReorderPortfolioImagesAction
{
    /** @param list<string> $order image uuids, first to last */
    public function execute(string $portfolioUuid, array $order): void
    {
        DB::transaction(static function () use ($portfolioUuid, $order): void {
            $portfolio = Portfolio::query()->where('uuid', $portfolioUuid)->lockForUpdate()->firstOrFail();
            $images = $portfolio->images()->get()->keyBy('uuid');

            if ($images->count() !== count($order) || $images->keys()->diff($order)->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'List every image of this portfolio exactly once.',
                ]);
            }

            foreach ($order as $position => $imageUuid) {
                $image = $images->get($imageUuid);

                if ($image !== null && $image->position !== $position) {
                    $image->position = $position;
                    $image->save();
                }
            }
        }, attempts: 3);
    }
}
