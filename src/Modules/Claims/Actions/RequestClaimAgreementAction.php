<?php

declare(strict_types=1);

namespace Modules\Claims\Actions;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Modules\Claims\Jobs\GenerateClaimAgreementJob;
use Modules\Claims\Models\Claim;
use Modules\Claims\Support\ClaimAccess;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\DocumentTemplateDirectory;

/**
 * Queues the agreement of a claim that has none: there was no template when it
 * was filed, or the job never finished. A written agreement is not replaced.
 */
final readonly class RequestClaimAgreementAction
{
    public function __construct(
        private DocumentTemplateDirectory $templates,
        private AuditPort $audit,
    ) {}

    /** @throws ValidationException|AuthorizationException */
    public function execute(string $claimUuid, User $actor): Claim
    {
        // Before any lookup, so this cannot be used to probe claims.
        if (! ClaimAccess::managesAll($actor)) {
            throw new AuthorizationException('Only a claim manager can generate an agreement.');
        }

        $claim = Claim::query()->where('uuid', $claimUuid)->firstOrFail();

        if ($claim->agreements()->exists()) {
            throw ValidationException::withMessages(['agreement' => 'This claim already has its agreement.']);
        }

        if (! $this->templates->hasCompanyAgreementHtml()) {
            throw ValidationException::withMessages(['agreement' => 'Add the company agreement template first.']);
        }

        GenerateClaimAgreementJob::dispatch($claim->uuid, $actor->id, onRequest: true)->afterCommit();
        $this->audit->log('claim.agreement_requested', $claim, [], $actor, 'claim');

        return $claim;
    }
}
