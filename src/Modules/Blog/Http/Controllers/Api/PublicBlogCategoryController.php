<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Modules\Blog\Data\PublicBlogCategoryCollectionData;
use Modules\Blog\Data\PublicBlogCategoryDetailData;
use Modules\Blog\Data\PublicBlogCategoryFilterData;
use Modules\Blog\Queries\PublicBlogCategoryQuery;

final readonly class PublicBlogCategoryController
{
    public function __construct(private PublicBlogCategoryQuery $query) {}

    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): PublicBlogCategoryCollectionData
    {
        $filters = PublicBlogCategoryFilterData::validateAndCreate($request->query());

        return $this->query->paginate($filters);
    }

    #[PathParameter('uuid', description: 'Active blog category UUID.', type: 'string', format: 'uuid')]
    public function show(string $uuid): PublicBlogCategoryDetailData
    {
        $category = $this->query->findByUuid($uuid) ?? abort(404);

        return new PublicBlogCategoryDetailData($category);
    }
}
