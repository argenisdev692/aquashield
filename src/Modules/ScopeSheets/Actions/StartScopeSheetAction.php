<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** Opens the scope sheet of a claim. A claim has one. */
final readonly class StartScopeSheetAction
{
    public function __construct(private ScopeSheetWorkspace $workspace) {}

    /** @throws ValidationException */
    public function execute(User $actor, string $claimUuid, ?string $description): ScopeSheet
    {
        $sheet = new ScopeSheet(['scope_sheet_description' => $description]);
        $sheet->claim_id = $this->workspace->claim($actor, $claimUuid)->id;
        $sheet->generated_by = $actor->id;

        try {
            // The unique index decides, so a double submit cannot open two.
            $sheet->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['scope_sheet' => 'This claim already has a scope sheet.']);
        }

        return $sheet;
    }
}
