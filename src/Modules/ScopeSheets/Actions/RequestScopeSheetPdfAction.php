<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\ScopeSheets\Jobs\GenerateScopeSheetPdfJob;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;
use Shared\Domain\Ports\AuditPort;

/**
 * Registers the scope sheet: queues the PDF of what it holds now. Asking again
 * after a change replaces the earlier PDF.
 */
final readonly class RequestScopeSheetPdfAction
{
    public function __construct(
        private ScopeSheetWorkspace $workspace,
        private AuditPort $audit,
    ) {}

    /** @throws ValidationException */
    public function execute(User $actor, string $claimUuid): ScopeSheet
    {
        $sheet = $this->workspace->find($actor, $claimUuid);

        if ($sheet->zones()->doesntExist()) {
            throw ValidationException::withMessages(['scope_sheet' => 'Add at least one affected area first.']);
        }

        GenerateScopeSheetPdfJob::dispatch($sheet->uuid, $actor->id)->afterCommit();
        $this->audit->log('scope_sheet.registered', $sheet, ['revision' => $sheet->revision], $actor, 'scope_sheet');

        return $sheet;
    }
}
