<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;

/**
 * The only restore path of web and API: a project type never returns to a
 * deleted service category. One that would refuses the whole request.
 */
final readonly class RestoreProjectTypesAction
{
    /**
     * @param array<int, string> $uuids
     * @return int project types restored; unknown and active ids are skipped
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            // Project type first, then category: the order SaveProjectTypeAction locks in.
            $categoryIds = ProjectType::query()
                ->onlyTrashed()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('service_category_id')
                ->unique();

            // The default scope hides deleted categories, so a missing row is one.
            $active = ServiceCategory::query()
                ->whereKey($categoryIds->values()->all())
                ->orderBy('id')
                ->sharedLock()
                ->pluck('id');

            if ($active->count() !== $categoryIds->count()) {
                throw ValidationException::withMessages([
                    'uuids' => 'Restore the service category first: a project type cannot return to a deleted one.',
                ]);
            }

            return ProjectType::query()->restoreEach($uuids);
        }, attempts: 3);
    }
}
