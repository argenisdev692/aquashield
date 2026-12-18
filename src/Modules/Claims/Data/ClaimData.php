<?php

declare(strict_types=1);

namespace Modules\Claims\Data;

use Modules\Claims\Models\Claim;
use Shared\Application\DTOs\SelectOptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One row of the claim list. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimData extends Data
{
    public function __construct(
        public string $uuid,
        public string $claimInternalId,
        public ?string $claimNumber,
        public string $policyNumber,
        public ?string $dateOfLoss,
        public SelectOptionData $claimStatus,
        public ?string $claimStatusColor,
        public SelectOptionData $typeDamage,
        public ?SelectOptionData $customer,
        public SelectOptionData $property,
        public ?SelectOptionData $insuranceCompany,
        public SelectOptionData $referredBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** Needs the relations of `ClaimBuilder::withListRelations()`. */
    public static function fromModel(Claim $claim): self
    {
        $customer = $claim->customer;
        $insurance = $claim->insuranceCompany;
        $referrer = $claim->referrer;

        return new self(
            uuid: $claim->uuid,
            claimInternalId: $claim->claim_internal_id,
            claimNumber: $claim->claim_number,
            policyNumber: $claim->policy_number,
            dateOfLoss: $claim->date_of_loss?->format('Y-m-d'),
            claimStatus: new SelectOptionData($claim->claimStatus->uuid, $claim->claimStatus->claim_status_name),
            claimStatusColor: $claim->claimStatus->background_color,
            typeDamage: new SelectOptionData($claim->typeDamage->uuid, $claim->typeDamage->type_damage_name),
            customer: $customer === null ? null : new SelectOptionData($customer->uuid, $customer->fullName()),
            property: new SelectOptionData($claim->property->uuid, $claim->property->addressLine()),
            insuranceCompany: $insurance === null ? null : new SelectOptionData($insurance->uuid, $insurance->insurance_company_name),
            referredBy: new SelectOptionData($referrer->uuid, trim($referrer->first_name.' '.$referrer->last_name)),
            createdAt: $claim->created_at?->toIso8601String(),
            updatedAt: $claim->updated_at?->toIso8601String(),
            deletedAt: $claim->deleted_at?->toIso8601String(),
        );
    }
}
