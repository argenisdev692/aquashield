<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;
use Modules\Zones\Models\Zone;

/** Adds an affected area at the end of the sheet. */
final readonly class AddScopeSheetZoneAction
{
    public function __construct(private ScopeSheetWorkspace $workspace) {}

    /** @throws ValidationException */
    public function execute(User $actor, string $claimUuid, string $zoneUuid, ?string $notes): ScopeSheet
    {
        return $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $locked) use ($zoneUuid, $notes): void {
            if ($locked->zones()->count() >= ScopeSheet::MAX_ZONES) {
                throw ValidationException::withMessages(['zone_uuid' => 'A scope sheet holds at most '.ScopeSheet::MAX_ZONES.' areas.']);
            }

            $zone = Zone::query()->where('uuid', $zoneUuid)->first();

            if ($zone === null) {
                throw ValidationException::withMessages(['zone_uuid' => 'Choose an active zone.']);
            }

            $area = new ScopeSheetZone(['zone_notes' => $notes]);
            $area->scope_sheet_id = $locked->id;
            $area->zone_id = $zone->id;
            $area->zone_order = (int) $locked->zones()->max('zone_order') + 1;
            $area->save();
        });
    }
}
