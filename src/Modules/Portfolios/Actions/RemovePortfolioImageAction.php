<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Support\PortfolioImageStorage;

/**
 * Removes one image and closes the gap, so positions stay 0..n-1. The object is
 * deleted after the commit: a failed delete leaves an orphan, never a row
 * pointing at nothing.
 */
final readonly class RemovePortfolioImageAction
{
    public function __construct(private PortfolioImageStorage $images) {}

    public function execute(string $portfolioUuid, string $imageUuid): void
    {
        $path = DB::transaction(static function () use ($portfolioUuid, $imageUuid): string {
            $portfolio = Portfolio::query()->where('uuid', $portfolioUuid)->lockForUpdate()->firstOrFail();
            $image = $portfolio->images()->where('uuid', $imageUuid)->firstOrFail();
            $path = $image->path;
            $image->delete();

            foreach ($portfolio->images()->get() as $position => $remaining) {
                if ($remaining->position !== $position) {
                    $remaining->position = $position;
                    $remaining->save();
                }
            }

            return $path;
        }, attempts: 3);

        $this->images->forget([$path]);
    }
}
