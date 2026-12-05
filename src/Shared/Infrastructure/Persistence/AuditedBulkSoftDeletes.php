<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Bulk soft delete and restore for an Eloquent builder whose model soft deletes
 * and has a public `uuid`.
 *
 * Rows change one by one inside one transaction, because a mass `update` fires
 * no model events and would leave no audit entry. They are locked in key order,
 * so two overlapping requests queue instead of deadlocking.
 */
trait AuditedBulkSoftDeletes
{
    /**
     * @param array<int, string> $uuids
     * @return int rows deleted; unknown and already deleted ids are skipped
     */
    public function deleteEach(array $uuids): int
    {
        return $this->changeEach($uuids, 'delete');
    }

    /**
     * @param array<int, string> $uuids
     * @return int rows restored; unknown and active ids are skipped
     */
    public function restoreEach(array $uuids): int
    {
        $trashed = (clone $this)
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNotNull($this->qualifyColumn('deleted_at'));

        return $trashed->changeEach($uuids, 'restore');
    }

    /**
     * @param array<int, string> $uuids
     * @param 'delete'|'restore' $operation
     */
    private function changeEach(array $uuids, string $operation): int
    {
        return $this->model->getConnection()->transaction(function () use ($uuids, $operation): int {
            // Cloned so a deadlock retry does not stack the constraints twice.
            return (clone $this)
                ->whereIn('uuid', $uuids)
                ->orderBy($this->model->getKeyName())
                ->lockForUpdate()
                ->get()
                ->filter(static fn (Model $row): bool => (bool) $row->{$operation}())
                ->count();
        }, attempts: 3);
    }
}
