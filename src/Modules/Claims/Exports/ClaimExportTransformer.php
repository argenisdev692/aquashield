<?php

declare(strict_types=1);

namespace Modules\Claims\Exports;

use Modules\Claims\Models\Claim;
use Modules\Claims\Queries\ClaimBuilder;
use Shared\Infrastructure\Export\ExportRows;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the claim exports. Streaming and rendering stay behind `ExportPort`. */
final readonly class ClaimExportTransformer
{
    /** @return list<string> */
    public function headers(): array
    {
        return [
            'Internal id', 'Claim number', 'Policy number', 'Claimant', 'Property', 'Status',
            'Damage', 'Date of loss', 'Insurance company', 'Referred by', 'Created at (UTC)',
        ];
    }

    /**
     * Chunked, with every relation loaded once per chunk.
     *
     * @param ClaimBuilder<Claim> $query
     * @return iterable<int, array<string, string|int|float>>
     */
    public function rows(ClaimBuilder $query, int $limit): iterable
    {
        /** @var Claim $claim */
        foreach (ExportRows::inListOrder($query->withListRelations(), $limit) as $claim) {
            $referrer = $claim->referrer;

            yield [
                'claim_internal_id' => SpreadsheetCell::sanitise($claim->claim_internal_id),
                'claim_number' => SpreadsheetCell::sanitise($claim->claim_number),
                'policy_number' => SpreadsheetCell::sanitise($claim->policy_number),
                'claimant' => SpreadsheetCell::sanitise($claim->customer?->fullName()),
                'property' => SpreadsheetCell::sanitise($claim->property->addressLine()),
                'status' => SpreadsheetCell::sanitise($claim->claimStatus->claim_status_name),
                'damage' => SpreadsheetCell::sanitise($claim->typeDamage->type_damage_name),
                'date_of_loss' => SpreadsheetCell::sanitise($claim->date_of_loss?->format('Y-m-d')),
                'insurance_company' => SpreadsheetCell::sanitise($claim->insuranceCompany?->insurance_company_name),
                'referred_by' => SpreadsheetCell::sanitise(trim($referrer->first_name.' '.$referrer->last_name)),
                'created_at' => SpreadsheetCell::sanitise($claim->created_at),
            ];
        }
    }
}
