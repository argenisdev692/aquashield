<?php

declare(strict_types=1);

namespace Modules\Estimates\Exports;

use Modules\Estimates\Data\EstimateData;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Queries\EstimateBuilder;
use Shared\Infrastructure\Export\ExportRows;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the estimate list exports. */
final readonly class EstimateExportTransformer
{
    /** @return list<string> */
    public function headers(): array
    {
        return ['Number', 'Claimant', 'Property', 'Type', 'Status', 'Total (RCV)', 'Net', 'Created by', 'Created at (UTC)'];
    }

    /**
     * @param EstimateBuilder<Estimate> $query
     * @param bool $numeric amounts as numbers, so a spreadsheet can add them up
     * @return iterable<int, array<string, string|int|float>>
     */
    public function rows(EstimateBuilder $query, int $limit, bool $numeric): iterable
    {
        /** @var Estimate $estimate */
        foreach (ExportRows::inListOrder($query->withListRelations(), $limit) as $estimate) {
            $row = EstimateData::fromModel($estimate);

            yield [
                'number' => SpreadsheetCell::sanitise($row->number),
                'claimant' => SpreadsheetCell::sanitise($row->claimant),
                'property' => SpreadsheetCell::sanitise($row->propertyAddress),
                'type' => SpreadsheetCell::sanitise($row->type),
                'status' => SpreadsheetCell::sanitise($row->status),
                'total' => $numeric ? (float) $row->total : $row->total,
                'net' => $numeric ? (float) $row->net : $row->net,
                'created_by' => SpreadsheetCell::sanitise($row->createdBy),
                'created_at' => SpreadsheetCell::sanitise($estimate->created_at),
            ];
        }
    }
}
