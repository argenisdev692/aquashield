<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\Ordering;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** Takes an area off the sheet with its photos, and closes the gap. */
final readonly class RemoveScopeSheetZoneAction
{
    public function __construct(
        private ScopeSheetWorkspace $workspace,
        private ScopeSheetPhotoStorage $storage,
    ) {}

    public function execute(User $actor, string $claimUuid, string $zoneUuid): ScopeSheet
    {
        $paths = [];

        $sheet = $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $locked) use ($zoneUuid, &$paths): void {
            $area = $locked->zones()->where('uuid', $zoneUuid)->firstOrFail();
            $paths = array_values($area->photos()->pluck('photo_path')->all());
            $area->delete();
            Ordering::number($locked->zones()->get()->all(), 'zone_order');
        });

        $this->storage->forget($paths);

        return $sheet;
    }
}
