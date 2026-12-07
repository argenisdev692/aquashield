<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\ServiceCategories\Models\ServiceCategory;

/**
 * The only delete path of web and API: soft deletes service categories that
 * hold no active project type; one that does refuses the whole request. The
 * categories stay locked until the commit, so no project type can be saved or
 * restored into one between the check and the delete.
 */
final readonly class DeleteServiceCategoriesAction
{
    /**
     * @param array<int, string> $uuids
     * @return int categories deleted; unknown and already deleted ids are skipped
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            // Key order, so two overlapping requests queue instead of deadlocking.
            $ids = ServiceCategory::query()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            // Read after the lock: a save that held a category has committed.
            $inUse = ServiceCategory::query()
                ->whereKey($ids->all())
                ->whereHas('projectTypes')
                ->withCount('projectTypes')
                ->orderBy('category')
                ->get();

            if ($inUse->isNotEmpty()) {
                $names = $inUse
                    ->map(static fn (ServiceCategory $category): string => $category->category.' ('.$category->project_types_count.')')
                    ->implode(', ');

                throw ValidationException::withMessages([
                    'uuids' => "Move or delete the project types first. Still in use: {$names}.",
                ]);
            }

            return ServiceCategory::query()->deleteEach($uuids);
        }, attempts: 3);
    }
}
