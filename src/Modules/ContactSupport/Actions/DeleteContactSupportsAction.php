<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Actions;

use Illuminate\Support\Facades\DB;
use Modules\ContactSupport\Models\ContactSupport;

/**
 * Soft delete, one or many. Rows are deleted one by one so each leaves its own
 * audit entry.
 */
final class DeleteContactSupportsAction
{
    /**
     * @param array<int, string> $uuids
     * @return int Rows deleted; unknown and already deleted ids are skipped.
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            $affected = 0;

            $contactSupports = ContactSupport::query()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($contactSupports as $contactSupport) {
                if ($contactSupport->delete()) {
                    $affected++;
                }
            }

            return $affected;
        }, attempts: 3);
    }
}
