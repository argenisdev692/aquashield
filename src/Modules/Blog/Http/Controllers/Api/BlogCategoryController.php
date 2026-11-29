<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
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

    #[Parameter('query', 'search', type: 'string', description: 'Name, slug or description contains this text.')]
    #[Parameter('query', 'status', type: 'string', description: 'One of: active, suspended.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at', description: 'Allowlisted field with optional - prefix.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = BlogCategoryFilterData::forTableQuery($request->query());

        return response()->json(BlogCategoryCollectionData::fromPaginator(
            $this->query->paginate($filters),
            $this->storage,
        ));
    }

    public function store(StoreBlogCategoryRequest $request, SaveBlogCategoryAction $action): JsonResponse
    {
        $category = $action->execute(null, $request->validated(), (int) $this->actor($request)->id);
        $category->load('user:id,uuid,first_name,last_name');

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage), 201);
    }

    #[PathParameter('uuid', description: 'Blog category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        $category = $this->query->findByUuid($uuid, withTrashed: true) ?? abort(404);

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage));
    }

    #[PathParameter('uuid', description: 'Blog category UUID.', type: 'string', format: 'uuid')]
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

    #[PathParameter('uuid', description: 'Blog category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    public function destroy(
        DeleteBlogCategoryRequest $request,
        string $uuid,
        DeleteBlogCategoryAction $action,
    ): JsonResponse {
        $category = $action->execute($uuid, $this->actor($request));
        $category->load('user:id,uuid,first_name,last_name');

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage));
    }

    #[PathParameter('uuid', description: 'Blog category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    public function restore(
        RestoreBlogCategoryRequest $request,
        string $uuid,
        RestoreBlogCategoryAction $action,
    ): JsonResponse {
        $category = $action->execute($uuid, $this->actor($request));
        $category->load('user:id,uuid,first_name,last_name');

        return response()->json(BlogCategoryDetailData::fromModel($category, $this->storage));
    }

    public function bulkDelete(
        BulkDeleteBlogCategoriesRequest $request,
        BulkDeleteBlogCategoriesAction $action,
    ): JsonResponse {
        $uuids = BulkUuidsData::from($request->validated())->uuids;

        return response()->json(new BlogCategoryBulkResultData($action->execute($uuids, $this->actor($request))));
    }

    public function bulkRestore(
        BulkRestoreBlogCategoriesRequest $request,
        BulkRestoreBlogCategoriesAction $action,
    ): JsonResponse {
        $uuids = BulkUuidsData::from($request->validated())->uuids;

        return response()->json(new BlogCategoryBulkResultData($action->execute($uuids, $this->actor($request))));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }
}
