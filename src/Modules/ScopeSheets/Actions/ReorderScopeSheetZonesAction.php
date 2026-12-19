<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\Ordering;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** Puts the affected areas in the order the PDF should print them. */
final readonly class ReorderScopeSheetZonesAction
{
    public function __construct(private ScopeSheetWorkspace $workspace) {}

    /**
     * @param list<string> $uuids
     *
     * @throws ValidationException
     */
    public function execute(User $actor, string $claimUuid, array $uuids): ScopeSheet
    {
        return $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $sheet) use ($uuids): void {
            Ordering::arrange($sheet->zones()->get(), $uuids, 'zone_order');
        });
    }
}
