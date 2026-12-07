<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;

/**
 * The only restore path of web and API: a portfolio never returns to a deleted
 * project type. One that would refuses the whole request. A portfolio with no
 * project type restores freely.
 */
final readonly class RestorePortfoliosAction
{
    /**
     * @param array<int, string> $uuids
     * @return int portfolios restored; unknown and active ids are skipped
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            // Portfolio first, then project type: the order SavePortfolioAction locks in.
            $typeIds = Portfolio::query()
                ->onlyTrashed()
                ->whereIn('uuid', $uuids)
                ->whereNotNull('project_type_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('project_type_id')
                ->unique();

            // The default scope hides deleted project types, so a missing row is one.
            $active = ProjectType::query()
                ->whereKey($typeIds->values()->all())
                ->orderBy('id')
                ->sharedLock()
                ->pluck('id');

            if ($active->count() !== $typeIds->count()) {
                throw ValidationException::withMessages([
                    'uuids' => 'Restore the project type first: a portfolio cannot return to a deleted one.',
                ]);
            }

            return Portfolio::query()->restoreEach($uuids);
        }, attempts: 3);
    }
}
