<?php

declare(strict_types=1);

namespace Modules\Invoices\Queries;

use App\Models\User;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Shared\Application\DTOs\SelectOptionData;

/** The claims an invoice may be opened on: the ones with an approved estimate. */
final readonly class InvoiceClaimOptionsQuery
{
    private const int LIMIT = 20;

    /** @return list<SelectOptionData> */
    public function search(User $actor, ?string $term): array
    {
        return array_values(Claim::query()
            ->visibleTo($actor)
            ->search($term)
            ->whereIn('id', Estimate::query()->where('status', EstimateStatus::Approved)->select('claim_id'))
            ->with(['customer:id,uuid,first_name,last_name,deleted_at', 'property:id,uuid,address,address_2,city,state,zip_code'])
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(self::option(...))
            ->all());
    }

    /** @param Claim $claim with `customer` and `property` */
    public static function option(Claim $claim): SelectOptionData
    {
        return new SelectOptionData(
            value: $claim->uuid,
            label: implode(' · ', array_filter([
                $claim->claim_internal_id,
                $claim->customer?->fullName(),
                $claim->property->addressLine(),
            ])),
        );
    }
}
