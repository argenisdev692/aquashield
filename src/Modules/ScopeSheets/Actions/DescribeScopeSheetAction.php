<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** Changes the description printed under the claim's facts. */
final readonly class DescribeScopeSheetAction
{
    public function __construct(private ScopeSheetWorkspace $workspace) {}

    public function execute(User $actor, string $claimUuid, ?string $description): ScopeSheet
    {
        return $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $sheet) use ($description): void {
            $sheet->scope_sheet_description = $description;
        });
    }
}
