<?php

declare(strict_types=1);

namespace Modules\Claims\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Modules\Claims\Mail\ClaimAssignedAdjusterMail;
use Modules\Claims\Models\ClaimPublicAdjuster;
use Modules\Claims\Support\ClaimDocuments;
use Shared\Domain\Ports\AuditPort;
use Shared\Infrastructure\Mail\MailInterface;

/** Tells the public adjuster about their claim, with the document when there is one. */
#[Tries(3)]
#[Timeout(60)]
#[Backoff(60)]
final class EmailAssignedAdjusterJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $assignmentUuid)
    {
        $this->onQueue(NotifyClaimPartiesJob::QUEUE);
    }

    public function handle(MailInterface $mail): void
    {
        $assignment = ClaimPublicAdjuster::query()->where('uuid', $this->assignmentUuid)->first();
        $claim = $assignment?->claim;

        // Someone else holds the claim now, or it is gone: nothing may leave.
        if ($assignment === null || $claim === null) {
            return;
        }

        // The relation reads deleted accounts too, and deleting one keeps its status.
        if ($assignment->adjuster->trashed() || ! $assignment->adjuster->isActive()) {
            return;
        }

        // Resolved only when there is a file, so an e-mail without one needs no store.
        $pdf = $assignment->full_pdf_path === null
            ? null
            : app(ClaimDocuments::class)->read($assignment->full_pdf_path);

        $mail->send($assignment->adjuster->email, ClaimAssignedAdjusterMail::of($claim, $assignment->adjuster, $pdf));
    }

    public function failed(): void
    {
        $claim = ClaimPublicAdjuster::query()->where('uuid', $this->assignmentUuid)->first()?->claim;

        if ($claim !== null) {
            app(AuditPort::class)->log('claim.adjuster_email_failed', $claim, [], null, 'claim');
        }
    }
}
