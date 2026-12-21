<?php

declare(strict_types=1);

namespace Modules\Estimates\Data;

use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateTotals;
use Modules\Estimates\Support\Hundredths;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One row of the list. Money is a two-decimal string. */
#[MapOutputName(SnakeCaseMapper::class)]
final class EstimateData extends Data
{
    public function __construct(
        public string $uuid,
        public string $number,
        public string $type,
        public string $status,
        public ?string $parentUuid,
        public string $claimUuid,
        public string $claimReference,
        public ?string $claimant,
        public string $propertyAddress,
        public string $total,
        public string $net,
        public string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** @param Estimate $estimate with the builder's list relations */
    public static function fromModel(Estimate $estimate): self
    {
        $claim = $estimate->claim;
        abort_if($claim === null, 404);

        return new self(
            uuid: $estimate->uuid,
            number: $claim->claim_internal_id.'-E'.$estimate->sequence,
            type: $estimate->type->value,
            status: $estimate->status->value,
            parentUuid: $estimate->parent?->uuid,
            claimUuid: $claim->uuid,
            claimReference: $claim->claim_internal_id,
            claimant: $claim->customer?->fullName(),
            propertyAddress: $claim->property->addressLine(),
            total: Hundredths::toDecimal($estimate->total_minor),
            net: Hundredths::toDecimal(EstimateTotals::net(
                $estimate->total_minor,
                $estimate->depreciation_minor,
                $estimate->deductible_minor,
            )),
            createdBy: trim($estimate->creator->first_name.' '.$estimate->creator->last_name),
            createdAt: $estimate->created_at?->toIso8601String(),
            updatedAt: $estimate->updated_at?->toIso8601String(),
            deletedAt: $estimate->deleted_at?->toIso8601String(),
        );
    }
}
