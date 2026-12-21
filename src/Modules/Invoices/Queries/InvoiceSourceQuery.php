<?php

declare(strict_types=1);

namespace Modules\Invoices\Queries;

use App\Models\User;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Models\Estimate;
use Modules\Invoices\Data\InvoiceSourceData;
use Modules\Invoices\Support\InvoiceSource;
use Shared\Application\DTOs\SelectOptionData;

/** What the new invoice form starts from: a claim the person reaches and one of its approved estimates. */
final readonly class InvoiceSourceQuery
{
    /**
     * Null when no claim was asked for, it is not theirs, or it has no approved estimate.
     *
     * @param string|null $estimateUuid which approved estimate is billed; the newest when none or unknown
     * @return array{claim: SelectOptionData, source: InvoiceSourceData}|null
     */
    public function for(User $actor, ?string $claimUuid, ?string $estimateUuid): ?array
    {
        if ($claimUuid === null) {
            return null;
        }

        $claim = Claim::query()->visibleTo($actor)->with(['customer', 'property'])->where('uuid', $claimUuid)->first();

        if ($claim === null) {
            return null;
        }

        $billable = array_values(InvoiceSource::billable($claim->id)->all());

        if ($billable === []) {
            return null;
        }

        $chosen = array_find($billable, static fn (Estimate $estimate): bool => $estimate->uuid === $estimateUuid) ?? $billable[0];

        return [
            'claim' => InvoiceClaimOptionsQuery::option($claim),
            'source' => InvoiceSourceData::build($claim, $billable, $chosen),
        ];
    }
}
