<?php

declare(strict_types=1);

namespace Modules\Portfolios\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Models\ProjectType;

/**
 * The only delete path of web and API: soft deletes project types that hold no
 * active portfolio; one that does refuses the whole request. The rows stay
 * locked until the commit, so no portfolio can be saved or restored into one
 * between the check and the delete.
 */
final readonly class DeleteProjectTypesAction
{
    /**
     * @param array<int, string> $uuids
     * @return int project types deleted; unknown and already deleted ids are skipped
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            // Key order, so two overlapping requests queue instead of deadlocking.
            $ids = ProjectType::query()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            // Read after the lock: a save that held a project type has committed.
            $inUse = ProjectType::query()
                ->whereKey($ids->all())
                ->whereHas('portfolios')
                ->withCount('portfolios')
                ->orderBy('title')
                ->get();

            if ($inUse->isNotEmpty()) {
                $titles = $inUse
                    ->map(static fn (ProjectType $type): string => $type->title.' ('.$type->portfolios_count.')')
                    ->implode(', ');

                throw ValidationException::withMessages([
                    'uuids' => "Move or delete the portfolios first. Still in use: {$titles}.",
                ]);
            }

            return ProjectType::query()->deleteEach($uuids);
        }, attempts: 3);
    }
}
