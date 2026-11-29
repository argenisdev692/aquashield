<?php

declare(strict_types=1);

namespace Modules\Post\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Post\Application\DTOs\PostPublicDetailData;
use Modules\Post\Application\DTOs\PublicPostFilterData;
use Modules\Post\Application\Ports\PostRepositoryPort;
use Modules\Post\Application\Queries\GetPublicPostHandler;
use Modules\Post\Application\Queries\ListPublicPostsHandler;
use Shared\Support\Pagination;

final readonly class PublicPostController
{
    #[QueryParameter('per_page', description: 'Rows per page, clamped to 1–100.', type: 'int', default: 15)]
    public function index(Request $request, PublicPostFilterData $filters, ListPublicPostsHandler $list): JsonResponse
    {
        return response()->json($list->handle(
            $filters,
            min(max($request->integer('per_page', Pagination::DEFAULT_PER_PAGE), 1), Pagination::MAX_PER_PAGE),
            min(max($request->integer('page', 1), 1), Pagination::MAX_PAGE),
        ));
    }

    public function show(string $slug, GetPublicPostHandler $get): JsonResponse
    {
        $post = $get->handle($slug);

        abort_if($post === null, 404);

        return response()->json(new PostPublicDetailData($post));
    }

    #[QueryParameter('per_page', description: 'Rows per page, clamped to 1–100.', type: 'int', default: 15)]
    public function categoryPosts(
        string $uuid,
        Request $request,
        PublicPostFilterData $filters,
        ListPublicPostsHandler $list,
        PostRepositoryPort $posts,
    ): JsonResponse {
        abort_unless($posts->categoryIsActive($uuid), 404);

        $categoryFilters = new PublicPostFilterData(
            search: $filters->search,
            categoryUuid: $uuid,
            sort: $filters->sort,
        );

        return response()->json($list->handle(
            $categoryFilters,
            min(max($request->integer('per_page', Pagination::DEFAULT_PER_PAGE), 1), Pagination::MAX_PER_PAGE),
            min(max($request->integer('page', 1), 1), Pagination::MAX_PAGE),
        ));
    }
}
