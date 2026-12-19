<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\ScopeSheets\Data\ScopeSheetLinkData;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\PrivateStoragePort;

/** A short-lived link to the PDF of a scope sheet the person reaches. */
final readonly class IssueScopeSheetPdfLinkAction
{
    /** The document holds personal data, so the link is short. */
    private const int LINK_MINUTES = 5;

    public function __construct(
        private ScopeSheetWorkspace $workspace,
        private PrivateStoragePort $storage,
        private AuditPort $audit,
    ) {}

    public function execute(User $actor, string $claimUuid): ScopeSheetLinkData
    {
        $claim = $this->workspace->claim($actor, $claimUuid);
        $sheet = ScopeSheet::query()->where('claim_id', $claim->id)->firstOrFail();
        $export = $sheet->export()->first();

        abort_if($export === null, 404, 'This scope sheet has no PDF yet.');

        $expiresAt = CarbonImmutable::now()->addMinutes(self::LINK_MINUTES);
        $url = $this->storage->temporaryUrl($export->full_pdf_path, $expiresAt, 'scope-sheet-'.$claim->uuid.'.pdf');

        $this->audit->log('scope_sheet.pdf_downloaded', $sheet, [], $actor, 'scope_sheet');

        return new ScopeSheetLinkData($url, $expiresAt->toIso8601String());
    }
}
