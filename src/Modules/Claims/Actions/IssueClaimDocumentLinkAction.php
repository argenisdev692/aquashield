<?php

declare(strict_types=1);

namespace Modules\Claims\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Modules\Claims\Data\ClaimDocumentLinkData;
use Modules\Claims\Enums\ClaimDocumentKind;
use Modules\Claims\Support\ClaimAccess;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\PrivateStoragePort;

/** A short-lived link to a document of a claim the person reaches. */
final readonly class IssueClaimDocumentLinkAction
{
    /** The document holds personal data, so the link is short. */
    private const int LINK_MINUTES = 5;

    public function __construct(
        private PrivateStoragePort $storage,
        private AuditPort $audit,
    ) {}

    public function execute(string $claimUuid, User $actor, ClaimDocumentKind $kind): ClaimDocumentLinkData
    {
        $claim = ClaimAccess::find($actor, $claimUuid);
        $path = match ($kind) {
            ClaimDocumentKind::Agreement => $claim->agreements()->first()?->full_pdf_path,
            ClaimDocumentKind::PublicAdjuster => $claim->publicAdjusters()->first()?->full_pdf_path,
        };

        abort_if($path === null, 404, 'This claim has no such document yet.');

        $expiresAt = CarbonImmutable::now()->addMinutes(self::LINK_MINUTES);
        $url = $this->storage->temporaryUrl($path, $expiresAt, 'claim-'.$claim->uuid.'.pdf');

        $this->audit->log('claim.document_downloaded', $claim, ['document' => $kind->name], $actor, 'claim');

        return new ClaimDocumentLinkData($url, $expiresAt->toIso8601String());
    }
}
