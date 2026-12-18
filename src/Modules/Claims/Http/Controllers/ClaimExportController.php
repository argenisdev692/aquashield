<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Generator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Claims\Data\ClaimFilterData;
use Modules\Claims\Exports\ClaimExportTransformer;
use Modules\Claims\Models\Claim;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\ExportPort;
use Shared\Support\ExportLimit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV, XLSX and PDF of the claim list, for the web and the API. Same filters and
 * same row scope as the list, behind its own `EXPORT_CLAIM` permission.
 */
final readonly class ClaimExportController
{
    public function __construct(
        private ExportPort $exporter,
        private AuditPort $audit,
    ) {}

    #[PathParameter('format', description: 'csv, xlsx or pdf.', type: 'string', example: 'csv')]
    #[Parameter('query', 'search', type: 'string')]
    #[Parameter('query', 'claim_status', type: 'string', format: 'uuid')]
    #[Parameter('query', 'type_damage', type: 'string', format: 'uuid')]
    #[Parameter('query', 'insurance_company', type: 'string', format: 'uuid')]
    #[Parameter('query', 'date_of_loss_from', type: 'string', format: 'date')]
    #[Parameter('query', 'date_of_loss_to', type: 'string', format: 'date')]
    #[Parameter('query', 'created_from', type: 'string', format: 'date')]
    #[Parameter('query', 'created_to', type: 'string', format: 'date')]
    #[Parameter('query', 'timezone', type: 'string')]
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

        $filters = ClaimFilterData::forTableQuery($request->query());
        $query = Claim::query()->visibleTo($actor)->matching($filters);

        $count = (clone $query)->toBase()->getCountForPagination();
        $limit = ExportLimit::ensureWithin($count, $format, ExportLimit::PDF_CHUNKED);
        $properties = ['format' => $format, 'rows' => $count, 'has_search' => $filters->search !== null && $filters->search !== ''];

        // Before the first byte: a dropped download has still received most rows.
        $this->audit->log('claim.export_started', null, $properties, $actor, 'claim');

        $transformer = new ClaimExportTransformer;
        $rows = $this->withCompletionAudit($transformer->rows($query, $limit), $properties, $actor);
        $filename = 'claims.'.$format;

        if ($format === 'pdf') {
            return $this->exporter->pdf($filename, 'exports.claims', [
                'title' => 'Claims',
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

        $this->audit->log('claim.exported', null, $properties, $actor, 'claim');
    }
}
