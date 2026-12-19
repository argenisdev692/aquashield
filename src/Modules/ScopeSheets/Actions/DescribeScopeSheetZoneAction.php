<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** Changes the notes of one affected area. */
final readonly class DescribeScopeSheetZoneAction
{
    public function __construct(private ScopeSheetWorkspace $workspace) {}

    public function execute(User $actor, string $claimUuid, string $zoneUuid, ?string $notes): ScopeSheet
    {
        return $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $sheet) use ($zoneUuid, $notes): void {
            $sheet->zones()->where('uuid', $zoneUuid)->firstOrFail()->update(['zone_notes' => $notes]);
        });
    }
}
