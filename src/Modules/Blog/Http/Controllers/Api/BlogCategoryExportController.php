<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Controllers\Api;

use Illuminate\Http\Request;
use Modules\Blog\Data\BlogCategoryFilterData;
use Modules\Blog\Exports\BlogCategoryExportTransformer;
use Modules\Blog\Queries\BlogCategoryQuery;
use Shared\Domain\Ports\ExportPort;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class BlogCategoryExportController
{
    public function __construct(
        private BlogCategoryQuery $query,
        private ExportPort $export,
    ) {}

    public function __invoke(Request $request, string $format): StreamedResponse
    {
        $filters = BlogCategoryFilterData::validateAndCreate($request->query());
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
