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
use Modules\Claims\Models\ClaimPublicAdjuster;
use Modules\Claims\Support\ClaimDocumentVariables;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\DocumentTemplateDirectory;
use Shared\Domain\Ports\HtmlPdfPort;
use Shared\Domain\Ports\PrivateStoragePort;

/**
 * Fills the adjuster's template with the claim, keeps the PDF in the private
 * store and then queues the e-mail to the adjuster. The adjuster is told even
 * when there is no document.
 */
#[Tries(3)]
#[Timeout(120)]
#[Backoff(60)]
#[UniqueFor(900)]
final class GenerateClaimAdjusterPdfJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Consumed by `worker-heavy`. */
    public const string QUEUE = 'heavy';

    public function __construct(public string $assignmentUuid)
    {
        $this->onQueue(self::QUEUE);
    }

    public function uniqueId(): string
    {
        return $this->assignmentUuid;
    }

    public function handle(
        DocumentTemplateDirectory $templates,
        ClaimDocumentVariables $variables,
        HtmlPdfPort $renderer,
        PrivateStoragePort $storage,
        AuditPort $audit,
    ): void {
        $assignment = ClaimPublicAdjuster::query()->where('uuid', $this->assignmentUuid)->first();
        $claim = $assignment?->claim;

        // Reassigned or deleted before the worker reached it.
        if ($assignment === null || $claim === null) {
            return;
        }

        if ($assignment->full_pdf_path === null) {
            $html = $templates->adjusterHtml($assignment->adjuster->uuid);

            if ($html === null) {
                Log::warning('claims.adjuster_without_html_template', ['claim' => $claim->uuid]);
            } else {
                // The key follows the assignment, so a retry overwrites its own file.
                $path = 'claim-documents/'.$claim->uuid.'/'.$assignment->uuid.'.pdf';
                $storage->put($path, $renderer->render($html, $variables->for($claim)));

                $assignment->full_pdf_path = $path;
                $assignment->save();
                $audit->log('claim.adjuster_document_generated', $claim, [], null, 'claim');
            }
        }

        EmailAssignedAdjusterJob::dispatch($assignment->uuid);
    }

    public function failed(): void
    {
        EmailAssignedAdjusterJob::dispatch($this->assignmentUuid);
    }
}
