<?php

declare(strict_types=1);

namespace Modules\Claims\Data;

use Modules\CauseOfLosses\Models\CauseOfLoss;
use Modules\Claims\Models\Claim;
use Modules\Claims\Models\ClaimAlliance;
use Modules\Customers\Models\Customer;
use Shared\Application\DTOs\SelectOptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A whole claim, as its screen and its edit form read it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimDetailData extends Data
{
    /**
     * @param list<SelectOptionData> $causesOfLoss
     * @param list<ClaimAllianceData> $alliances
     * @param list<ClaimSignerData> $signers the claimant first
     */
    public function __construct(
        public ClaimData $summary,
        public ?string $customerEmail,
        public ?string $customerCellPhone,
        public ?SelectOptionData $publicCompany,
        public ?SelectOptionData $mortgageCompany,
        public ?string $descriptionOfLoss,
        public ?string $damageDescription,
        public ?string $scopeOfWork,
        public ?int $numberOfFloors,
        public ?string $claimDate,
        public ?string $workDate,
        public ?bool $customerReviewed,
        public array $causesOfLoss,
        public array $alliances,
        public ?ClaimPublicAdjusterData $publicAdjuster,
        public bool $agreementReady,
        public array $signers,
    ) {}

    /** Needs the relations of `ClaimBuilder::withDetailRelations()`. */
    public static function fromModel(Claim $claim): self
    {
        $public = $claim->publicCompany;
        $mortgage = $claim->mortgageCompany;
        $adjuster = $claim->publicAdjusters->first();
        $roles = $claim->property->customers->mapWithKeys(
            static fn (Customer $customer): array => [$customer->id => $customer->pivot->role->value],
        );

        return new self(
            summary: ClaimData::fromModel($claim),
            customerEmail: $claim->customer?->email,
            customerCellPhone: $claim->customer?->cell_phone,
            publicCompany: $public === null ? null : new SelectOptionData($public->uuid, $public->public_company_name),
            mortgageCompany: $mortgage === null ? null : new SelectOptionData($mortgage->uuid, $mortgage->mortgage_company_name),
            descriptionOfLoss: $claim->description_of_loss,
            damageDescription: $claim->damage_description,
            scopeOfWork: $claim->scope_of_work,
            numberOfFloors: $claim->number_of_floors,
            claimDate: $claim->claim_date?->format('Y-m-d'),
            workDate: $claim->work_date?->format('Y-m-d'),
            customerReviewed: $claim->customer_reviewed,
            causesOfLoss: array_values($claim->causesOfLoss
                ->map(static fn (CauseOfLoss $cause): SelectOptionData => new SelectOptionData($cause->uuid, $cause->cause_loss_name))
                ->all()),
            alliances: array_values($claim->alliances
                ->map(static fn (ClaimAlliance $row): ClaimAllianceData => ClaimAllianceData::fromModel($row))
                ->all()),
            publicAdjuster: $adjuster === null ? null : ClaimPublicAdjusterData::fromModel($adjuster),
            agreementReady: $claim->agreements->isNotEmpty(),
            signers: array_values($claim->contacts()
                ->map(static fn (Customer $customer): ClaimSignerData => new ClaimSignerData(
                    customerUuid: $customer->uuid,
                    name: trim($customer->first_name.' '.$customer->last_name),
                    role: $roles->get($customer->id),
                    isClaimant: $customer->id === $claim->customer_id,
                ))
                ->all()),
        );
    }
}
