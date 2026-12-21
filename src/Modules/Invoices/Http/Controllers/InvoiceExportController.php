<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Generator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Invoices\Data\InvoiceFilterData;
use Modules\Invoices\Exports\InvoiceExportTransformer;
use Modules\Invoices\Models\Invoice;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\ExportPort;
use Shared\Support\ExportLimit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV, XLSX and PDF of the invoice list: same filters and row scope as the
 * list, behind its own `EXPORT_INVOICE` permission.
 */
final readonly class InvoiceExportController
{
    public function __construct(
        private ExportPort $exporter,
        private AuditPort $audit,
    ) {}

    #[PathParameter('format', description: 'csv, xlsx or pdf.', type: 'string', example: 'csv')]
    #[Parameter('query', 'search', type: 'string')]
    #[Parameter('query', 'status', type: 'string')]
    #[Parameter('query', 'claim', type: 'string', format: 'uuid')]
    #[Parameter('query', 'date_from', type: 'string', format: 'date')]
    #[Parameter('query', 'date_to', type: 'string', format: 'date')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at')]
    #[OpenApiResponse(200, 'CSV export', mediaType: 'text/csv', type: 'string', format: 'binary')]
    #[OpenApiResponse(200, 'XLSX export', mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', type: 'string', format: 'binary')]
    #[OpenApiResponse(200, 'PDF export', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error (with `errors`), or export limit exceeded (message only)', type: 'array{message: string, errors?: array<string, list<string>>}')]
    public function __invoke(Request $request, string $format): StreamedResponse|Response
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $filters = InvoiceFilterData::forTableQuery($request->query());
        $query = Invoice::query()->visibleTo($actor)->matching($filters);

        $count = (clone $query)->toBase()->getCountForPagination();
        $limit = ExportLimit::ensureWithin($count, $format, ExportLimit::PDF_CHUNKED);
        $properties = ['format' => $format, 'rows' => $count, 'has_search' => $filters->search !== null && $filters->search !== ''];

        // Before the first byte: a dropped download has still received most rows.
        $this->audit->log('invoice.export_started', null, $properties, $actor, 'invoice');

        $transformer = new InvoiceExportTransformer;
        $rows = $this->withCompletionAudit($transformer->rows($query, $limit, numeric: $format !== 'pdf'), $properties, $actor);
        $filename = 'invoices.'.$format;

        if ($format === 'pdf') {
            return $this->exporter->pdf($filename, 'exports.invoices', [
                'title' => 'Invoices',
                'columns' => $transformer->headers(),
                'rows' => $rows,
            ]);
        }

        return $this->exporter->tabular($filename, $transformer->headers(), $rows);
    }

    /**
     * @param iterable<int, array<string, string|int|float>> $rows
     * @param array<string, string|int|bool> $properties
     * @return Generator<int, array<string, string|int|float>>
     */
    private function withCompletionAudit(iterable $rows, array $properties, User $actor): Generator
    {
        foreach ($rows as $row) {
            yield $row;
        }

        $this->audit->log('invoice.exported', null, $properties, $actor, 'invoice');
    }
}
