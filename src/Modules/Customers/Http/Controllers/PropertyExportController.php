<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Generator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Customers\Data\PropertyFilterData;
use Modules\Customers\Exports\PropertyExportTransformer;
use Modules\Customers\Models\Property;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\ExportPort;
use Shared\Support\ExportLimit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV, XLSX and PDF of the property list, for the web and the API. It reads the
 * same filter contract as the list, so it can never drop a filter, and the
 * route carries `EXPORT_PROPERTY`: an export of personal data (a home address tied to a person) is its own right.
 */
final readonly class PropertyExportController
{
    public function __construct(
        private ExportPort $exporter,
        private AuditPort $audit,
    ) {}

    #[PathParameter('format', description: 'csv, xlsx or pdf.', type: 'string', example: 'csv')]
    #[Parameter('query', 'search', type: 'string')]
    #[Parameter('query', 'state', type: 'string')]
    #[Parameter('query', 'country', type: 'string')]
    #[Parameter('query', 'customer', type: 'string', format: 'uuid')]
    #[Parameter('query', 'created_from', type: 'string', format: 'date')]
    #[Parameter('query', 'created_to', type: 'string', format: 'date')]
    #[Parameter('query', 'timezone', type: 'string', description: 'IANA zone of the two dates; UTC when omitted.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'address')]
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

        $filters = PropertyFilterData::forTableQuery($request->query());
        $query = Property::query()->matching($filters);

        $count = (clone $query)->toBase()->getCountForPagination();
        $limit = ExportLimit::ensureWithin($count, $format, ExportLimit::PDF_CHUNKED);

        $properties = ['format' => $format, 'rows' => $count, 'has_search' => $filters->search !== null && $filters->search !== ''];

        // Before the first byte: a client that drops the download near the end has
        // still received almost everything, and the completion entry never comes.
        $this->audit->log('property.export_started', null, $properties, $actor, 'properties');

        $transformer = new PropertyExportTransformer;
        $rows = $this->withCompletionAudit($transformer->rows($query, $limit), $properties, $actor);
        $filename = 'properties.'.$format;

        if ($format === 'pdf') {
            return $this->exporter->pdf($filename, 'exports.properties', [
                'title' => 'Properties',
                'columns' => $transformer->headers(),
                'rows' => $rows,
            ]);
        }

        return $this->exporter->tabular($filename, $transformer->headers(), $rows);
    }

    /**
     * `property.exported` is the completion entry: written once every row was
     * produced, so it never claims a file nobody received. The start entry
     * (`property.export_started`) covers the download that never finishes.
     *
     * @param iterable<int, array<string, string|int|float>> $rows
     * @param array<string, string|int|bool> $properties
     * @return Generator<int, array<string, string|int|float>>
     */
    private function withCompletionAudit(iterable $rows, array $properties, User $actor): Generator
    {
        foreach ($rows as $row) {
            yield $row;
        }

        $this->audit->log('property.exported', null, $properties, $actor, 'properties');
    }
}
