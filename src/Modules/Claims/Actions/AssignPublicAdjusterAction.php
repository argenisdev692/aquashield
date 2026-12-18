<?php

declare(strict_types=1);

namespace Modules\Claims\Actions;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Claims\Jobs\GenerateClaimAdjusterPdfJob;
use Modules\Claims\Models\Claim;
use Modules\Claims\Models\ClaimPublicAdjuster;
use Modules\Claims\Support\ClaimAccess;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\DocumentTemplateDirectory;

/**
 * Gives a claim its public adjuster and queues what follows: the document and
 * the e-mail to the adjuster.
 *
 * Invariants held here:
 * - only a claim manager assigns an adjuster;
 * - the adjuster is an active account with the public adjuster role;
 * - a claim has one active adjuster.
 */
final readonly class AssignPublicAdjusterAction
{
    public function __construct(
        private DocumentTemplateDirectory $templates,
        private AuditPort $audit,
    ) {}

    /** @throws ValidationException|AuthorizationException */
    public function execute(string $claimUuid, string $adjusterUuid, User $actor): Claim
    {
        // Before any lookup, so this cannot be used to probe claims or accounts.
        if (! ClaimAccess::managesAll($actor)) {
            throw new AuthorizationException('Only a claim manager can assign a public adjuster.');
        }

        [$claim, $assignment] = DB::transaction(
            fn (): array => $this->assign($claimUuid, $adjusterUuid, $actor),
            attempts: 3,
        );

        // Assigning the same person again only retries a document that is missing
        // because there was no template the first time.
        if ($assignment->wasRecentlyCreated
            || ($assignment->full_pdf_path === null && $this->templates->hasAdjusterHtml($adjusterUuid))) {
            GenerateClaimAdjusterPdfJob::dispatch($assignment->uuid)->afterCommit();
        }

        return $claim;
    }

    /** @return array{Claim, ClaimPublicAdjuster} */
    private function assign(string $claimUuid, string $adjusterUuid, User $actor): array
    {
        // The lock on the claim serialises two assignments of the same claim.
        $claim = Claim::query()->where('uuid', $claimUuid)->lockForUpdate()->firstOrFail();
        $adjuster = User::query()->publicAdjusters()->where('uuid', $adjusterUuid)->first();

        if ($adjuster === null || ! $adjuster->isActive()) {
            throw ValidationException::withMessages(['public_adjuster_uuid' => 'This public adjuster is not available.']);
        }

        $current = $claim->publicAdjusters()->first();

        if ($current !== null && $current->public_adjuster_id === $adjuster->id) {
            return [$claim, $current];
        }

        $current?->delete();

        $assignment = new ClaimPublicAdjuster;
        $assignment->user_id = $actor->id;
        $assignment->claim_id = $claim->id;
        $assignment->public_adjuster_id = $adjuster->id;
        $assignment->save();

        // Moves the version an editor compares.
        $claim->touch();
        $this->audit->log('claim.public_adjuster_assigned', $claim, ['adjuster_uuid' => $adjuster->uuid], $actor, 'claim');

        return [$claim, $assignment];
    }
}
