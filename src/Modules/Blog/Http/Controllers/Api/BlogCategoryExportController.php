<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Modules\Blog\Data\BlogCategoryFilterData;
use Modules\Blog\Exports\BlogCategoryExportTransformer;
use Modules\Blog\Queries\BlogCategoryQuery;
use Shared\Domain\Ports\ExportPort;
use Shared\Support\ExportLimit;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class BlogCategoryExportController
{
    public function __construct(
        private BlogCategoryQuery $query,
        private ExportPort $export,
    ) {}

    #[PathParameter('format', description: 'Export format.', type: 'string', example: 'csv')]
    #[Parameter('query', 'search', type: 'string')]
    #[Parameter('query', 'status', type: 'string', description: 'One of: active, suspended.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15)]
    #[OpenApiResponse(200, 'CSV export', mediaType: 'text/csv', type: 'string', format: 'binary')]
    #[OpenApiResponse(200, 'XLSX export', mediaType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', type: 'string', format: 'binary')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error or export limit exceeded', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function __invoke(Request $request, string $format): StreamedResponse
    {
        $filters = BlogCategoryFilterData::forTableQuery($request->query());
        ExportLimit::ensureWithin($this->query->count($filters), $format);

        $rows = $this->query->stream($filters)
            ->map(BlogCategoryExportTransformer::transform(...));

        return $this->export->tabular(
            "blog-categories.{$format}",
            [
                'uuid',
                'blog_category_name',
                'blog_category_slug',
                'blog_category_description',
                'blog_category_image',
                'status',
                'created_by',
                'created_at',
                'updated_at',
                'deleted_at',
            ],
            $rows,
        );
    }
}
