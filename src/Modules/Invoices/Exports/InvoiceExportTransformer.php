<?php

declare(strict_types=1);

namespace Modules\Invoices\Exports;

use Modules\Invoices\Data\InvoiceData;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Queries\InvoiceBuilder;
use Shared\Infrastructure\Export\ExportRows;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the invoice list exports. */
final readonly class InvoiceExportTransformer
{
    /** @return list<string> */
    public function headers(): array
    {
        return ['Number', 'Invoice date', 'Claim', 'Bill to', 'Status', 'Total', 'Paid', 'Balance due', 'Created by'];
    }

    /**
     * @param InvoiceBuilder<Invoice> $query
     * @param bool $numeric amounts as numbers, so a spreadsheet can add them up
     * @return iterable<int, array<string, string|int|float>>
     */
    public function rows(InvoiceBuilder $query, int $limit, bool $numeric): iterable
    {
        /** @var Invoice $invoice */
        foreach (ExportRows::inListOrder($query->withListRelations(), $limit) as $invoice) {
            $row = InvoiceData::fromModel($invoice);

            yield [
                'number' => SpreadsheetCell::sanitise($row->number),
                'invoice_date' => SpreadsheetCell::sanitise($row->invoiceDate),
                'claim' => SpreadsheetCell::sanitise($row->claimReference),
                'bill_to' => SpreadsheetCell::sanitise($row->billToName),
                'status' => SpreadsheetCell::sanitise($row->status),
                'total' => $numeric ? (float) $row->total : $row->total,
                'paid' => $numeric ? (float) $row->amountPaid : $row->amountPaid,
                'balance_due' => $numeric ? (float) $row->balanceDue : $row->balanceDue,
                'created_by' => SpreadsheetCell::sanitise($row->createdBy),
            ];
        }
    }
}
