<?php

declare(strict_types=1);

namespace Modules\Claims\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Log;
use Modules\Claims\Models\Claim;
use Modules\Claims\Models\ClaimAgreement;
use Modules\Claims\Support\ClaimDocumentVariables;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\DocumentTemplateDirectory;
use Shared\Domain\Ports\HtmlPdfPort;
use Shared\Domain\Ports\PrivateStoragePort;

/**
 * The last step of filing a claim: fills the company agreement, keeps the PDF in
 * the private store and then queues the notifications. They go out even when
 * there is no document. Asked for again later (`RequestClaimAgreementAction`), it
 * tells only the signers, and only once there is a document to hand them.
 */
#[Tries(3)]
#[Timeout(120)]
#[Backoff(60)]
#[UniqueFor(900)]
final class GenerateClaimAgreementJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Consumed by `worker-heavy`. */
    public const string QUEUE = 'heavy';

    public function __construct(
        public string $claimUuid,
        public int $authorId,
        public bool $onRequest = false,
    ) {
        $this->onQueue(self::QUEUE);
    }

    public function uniqueId(): string
    {
        return $this->claimUuid;
    }

    public function handle(
        DocumentTemplateDirectory $templates,
        ClaimDocumentVariables $variables,
        HtmlPdfPort $renderer,
        PrivateStoragePort $storage,
        AuditPort $audit,
    ): void {
        $claim = Claim::query()->where('uuid', $this->claimUuid)->first();

        // Deleted before the worker reached it: there is nothing to file.
        if ($claim === null) {
            return;
        }

        if ($claim->agreements()->doesntExist()) {
            $html = $templates->companyAgreementHtml();

            if ($html === null) {
                Log::warning('claims.without_company_agreement_template', ['claim' => $claim->uuid]);
            } else {
                // The key follows the claim, so a retry overwrites its own file.
                $path = 'claim-documents/'.$claim->uuid.'/agreement.pdf';
                $storage->put($path, $renderer->render($html, $variables->for($claim)));

                $agreement = new ClaimAgreement;
                $agreement->claim_id = $claim->id;
                $agreement->user_id = $this->authorId;
                $agreement->full_pdf_path = $path;
                $agreement->save();
                $audit->log('claim.agreement_generated', $claim, [], null, 'claim');
            }
        }

        if (! $this->onRequest) {
            NotifyClaimPartiesJob::dispatch($claim->uuid);
        } elseif ($claim->agreements()->exists()) {
            NotifyClaimPartiesJob::dispatch($claim->uuid, toOffice: false);
        }
    }

    public function failed(): void
    {
        // The filing is announced anyway; a later request that fails says nothing.
        if (! $this->onRequest) {
            NotifyClaimPartiesJob::dispatch($this->claimUuid);
        }
    }
}
