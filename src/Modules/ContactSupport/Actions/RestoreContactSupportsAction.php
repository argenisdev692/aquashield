<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Actions;

use Illuminate\Support\Facades\DB;
use Modules\ContactSupport\Models\ContactSupport;

/** Restore soft-deleted messages, one or many, each with its own audit entry. */
final class RestoreContactSupportsAction
{
    /**
     * @param array<int, string> $uuids
     * @return int Rows restored; unknown and live ids are skipped.
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            $affected = 0;

            $contactSupports = ContactSupport::onlyTrashed()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($contactSupports as $contactSupport) {
                if ($contactSupport->restore()) {
                    $affected++;
                }
            }

            return $affected;
        }, attempts: 3);
    }
}
