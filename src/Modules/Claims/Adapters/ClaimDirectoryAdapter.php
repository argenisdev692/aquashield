<?php

declare(strict_types=1);

namespace Modules\Claims\Adapters;

use App\Models\User;
use Modules\Claims\Models\Claim;
use Modules\Claims\Support\ClaimAccess;
use Modules\Claims\Support\ClaimDocumentVariables;
use Shared\Domain\Ports\ClaimDirectory;
use Shared\Domain\ValueObjects\ClaimHeading;

/** `ClaimDirectory` over the claim's own access rule and document values. */
final readonly class ClaimDirectoryAdapter implements ClaimDirectory
{
    public function __construct(private ClaimDocumentVariables $variables) {}

    public function reach(int $actorId, string $claimUuid): ClaimHeading
    {
        $claim = ClaimAccess::find(User::query()->findOrFail($actorId), $claimUuid);
        $claim->load([
            'customer:id,uuid,first_name,last_name,deleted_at',
            'property:id,uuid,address,address_2,city,state,zip_code',
        ]);
        $property = $claim->property;

        return new ClaimHeading(
            id: $claim->id,
            uuid: $claim->uuid,
            reference: $claim->claim_internal_id,
            claimantName: trim(($claim->customer->first_name ?? '').' '.($claim->customer->last_name ?? '')),
            address: implode(', ', array_filter([
                $property->address,
                $property->address_2,
                $property->city,
                trim($property->state.' '.$property->zip_code),
            ])),
        );
    }

    public function documentValues(int $claimId): array
    {
        return $this->variables->for(Claim::query()->withTrashed()->findOrFail($claimId));
    }
}
