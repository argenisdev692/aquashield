<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Controllers\Api;

use Illuminate\Http\Request;
use Modules\Blog\Data\PublicBlogCategoryCollectionData;
use Modules\Blog\Data\PublicBlogCategoryDetailData;
use Modules\Blog\Data\PublicBlogCategoryFilterData;
use Modules\Blog\Queries\PublicBlogCategoryQuery;

final readonly class PublicBlogCategoryController
{
    public function __construct(private PublicBlogCategoryQuery $query) {}

    public function index(Request $request): PublicBlogCategoryCollectionData
    {
        $filters = PublicBlogCategoryFilterData::validateAndCreate($request->query());

        return $this->query->paginate($filters);
    }

    public function show(string $uuid): PublicBlogCategoryDetailData
    {
        $category = $this->query->findByUuid($uuid) ?? abort(404);

        return new PublicBlogCategoryDetailData($category);
    }
}
