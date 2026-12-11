<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Generator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\DocumentTemplates\Data\DocumentTemplateFilterData;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Exports\DocumentTemplateExportTransformer;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\ExportPort;
use Shared\Support\ExportLimit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV, XLSX and PDF of any template list, for the web and the API. It reads
 * the same filter contract as the list, so it can never drop a filter.
 */
final readonly class TemplateExportController
{
    public function __construct(
        private ExportPort $exporter,
        private AuditPort $audit,
    ) {}

    #[PathParameter('format', description: 'csv, xlsx or pdf.', type: 'string', example: 'csv')]
    #[Parameter('query', 'search', type: 'string')]
    #[Parameter('query', 'type', type: 'string')]
    #[Parameter('query', 'uploaded_by', type: 'string', format: 'uuid')]
    #[Parameter('query', 'alliance_company', type: 'string', format: 'uuid')]
    #[Parameter('query', 'public_adjuster', type: 'string', format: 'uuid')]
    #[Parameter('query', 'date_from', type: 'string', format: 'date')]
    #[Parameter('query', 'date_to', type: 'string', format: 'date')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at')]
    #[OpenApiResponse(200, 'CSV export', mediaType: 'text/csv', type: 'string', format: 'binary')]
    #[OpenApiResponse(200, 'XLSX export', mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', type: 'string', format: 'binary')]
    #[OpenApiResponse(200, 'PDF export', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error or export limit exceeded', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function __invoke(Request $request, string $format): StreamedResponse|Response
    {
        $kind = TemplateKind::ofRequest($request);
        $filters = DocumentTemplateFilterData::forTableQuery($request->query());
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $query = $kind->queryFor($actor)->matching($filters)->withListRelations();

        $count = (clone $query)->toBase()->getCountForPagination();
        // The limit also caps the stream, so a row added meanwhile cannot push past it.
        $limit = ExportLimit::ensureWithin($count, $format);

        $transformer = new DocumentTemplateExportTransformer($kind);
        $rows = $this->withCompletionAudit(
            $transformer->rows($query->limit($limit)),
            $kind->auditEvent('exported'),
            ['format' => $format, 'rows' => $count],
            $request->user(),
        );
        $filename = $kind->slug().'.'.$format;

        if ($format === 'pdf') {
            return $this->exporter->pdf($filename, 'exports.document-templates', [
                'title' => ucfirst($kind->label()).'s',
                'columns' => $transformer->headers(),
                'rows' => $rows,
            ]);
        }

        return $this->exporter->tabular($filename, $transformer->headers(), $rows);
    }

    /**
     * Audited once the rows were produced, so an aborted download leaves no
     * entry claiming a file nobody received.
     *
     * @param iterable<int, array<string, string|int|float>> $rows
     * @param array<string, string|int> $properties
     * @return Generator<int, array<string, string|int|float>>
     */
    private function withCompletionAudit(iterable $rows, string $event, array $properties, ?object $actor): Generator
    {
        foreach ($rows as $row) {
            yield $row;
        }

        $this->audit->log($event, null, $properties, $actor, 'document-templates');
    }
}
