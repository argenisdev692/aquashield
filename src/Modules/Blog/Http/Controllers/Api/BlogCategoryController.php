<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Blog\Actions\BulkDeleteBlogCategoriesAction;
use Modules\Blog\Actions\BulkRestoreBlogCategoriesAction;
use Modules\Blog\Actions\DeleteBlogCategoryAction;
use Modules\Blog\Actions\RestoreBlogCategoryAction;
use Modules\Blog\Actions\SaveBlogCategoryAction;
use Modules\Blog\Data\BlogCategoryBulkResultData;
use Modules\Blog\Data\BlogCategoryCollectionData;
use Modules\Blog\Data\BlogCategoryDetailData;
use Modules\Blog\Data\BlogCategoryFilterData;
use Modules\Blog\Http\Requests\BulkDeleteBlogCategoriesRequest;
use Modules\Blog\Http\Requests\BulkRestoreBlogCategoriesRequest;
use Modules\Blog\Http\Requests\DeleteBlogCategoryRequest;
use Modules\Blog\Http\Requests\RestoreBlogCategoryRequest;
use Modules\Blog\Http\Requests\StoreBlogCategoryRequest;
use Modules\Blog\Http\Requests\UpdateBlogCategoryRequest;
use Modules\Blog\Queries\BlogCategoryQuery;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Ports\StoragePort;

final readonly class BlogCategoryController
{
    public function __construct(
        private BlogCategoryQuery $query,
        private StoragePort $storage,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = BlogCategoryFilterData::validateAndCreate($request->query());

        return response()->json(BlogCategoryCollectionData::fromPaginator(
            $this->query->paginate($filters),
            $this->storage,
        ));
    }

    public function store(StoreBlogCategoryRequest $request, SaveBlogCategoryAction $action): JsonResponse
    {
        $user = $request->user();
        $category = $action->execute(null, $request->validated(), (int) $user->id);
        $category->load('user:id,uuid,first_name,last_name');

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage), 201);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $category = $this->query->findByUuid($uuid, withTrashed: true) ?? abort(404);

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage));
    }

    public function update(
        UpdateBlogCategoryRequest $request,
        string $uuid,
        SaveBlogCategoryAction $action,
    ): JsonResponse {
        $category = $this->query->findByUuid($uuid) ?? abort(404);
        $saved = $action->execute($category, $request->validated(), (int) $category->user_id);
        $saved->load('user:id,uuid,first_name,last_name');

        return response()->json(BlogCategoryDetailData::fromModel($saved, $this->storage));
    }

    public function destroy(
        DeleteBlogCategoryRequest $request,
        string $uuid,
        DeleteBlogCategoryAction $action,
    ): JsonResponse {
        $category = $action->execute($uuid);
        $category->load('user:id,uuid,first_name,last_name');

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage));
    }

    public function restore(
        RestoreBlogCategoryRequest $request,
        string $uuid,
        RestoreBlogCategoryAction $action,
    ): JsonResponse {
        $category = $action->execute($uuid);
        $category->load('user:id,uuid,first_name,last_name');

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage));
    }

    public function bulkDelete(
        BulkDeleteBlogCategoriesRequest $request,
        BulkDeleteBlogCategoriesAction $action,
    ): JsonResponse {
        $uuids = BulkUuidsData::from($request->validated())->uuids;

        return response()->json(new BlogCategoryBulkResultData($action->execute($uuids)));
    }

    public function bulkRestore(
        BulkRestoreBlogCategoriesRequest $request,
        BulkRestoreBlogCategoriesAction $action,
    ): JsonResponse {
        $uuids = BulkUuidsData::from($request->validated())->uuids;

        return response()->json(new BlogCategoryBulkResultData($action->execute($uuids)));
    }
}
