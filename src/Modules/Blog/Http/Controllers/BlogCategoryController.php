<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Blog\Actions\BulkDeleteBlogCategoriesAction;
use Modules\Blog\Actions\BulkRestoreBlogCategoriesAction;
use Modules\Blog\Actions\DeleteBlogCategoryAction;
use Modules\Blog\Actions\RestoreBlogCategoryAction;
use Modules\Blog\Actions\SaveBlogCategoryAction;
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
use Modules\Blog\Support\BlogCategoryPermissions;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Ports\StoragePort;

/**
 * Inertia transport for Blog category management.
 *
 * The JSON API remains a separate controller. This adapter reuses the same
 * query and actions so page visits, writes and exports cannot drift.
 */
final readonly class BlogCategoryController
{
    public function __construct(
        private BlogCategoryQuery $query,
        private StoragePort $storage,
        private SaveBlogCategoryAction $save,
        private DeleteBlogCategoryAction $delete,
        private RestoreBlogCategoryAction $restore,
        private BulkDeleteBlogCategoriesAction $bulkDelete,
        private BulkRestoreBlogCategoriesAction $bulkRestore,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $filters = BlogCategoryFilterData::forTableQuery($request->query());
        $categories = BlogCategoryCollectionData::fromPaginator(
            $this->query->paginate($filters),
            $this->storage,
        );

        return inertia('BlogCategories/Index', [
            'categories' => $categories,
            'filters' => $filters,
            ...$this->abilities($this->actor($request)),
        ]);
    }

    public function create(): InertiaResponse
    {
        return inertia('BlogCategories/Create');
    }

    public function show(Request $request, string $uuid): InertiaResponse
    {
        $category = $this->query->findByUuid($uuid, withTrashed: true) ?? abort(404);
        $actor = $this->actor($request);
        $deleted = $category->deleted_at !== null;

        return inertia('BlogCategories/Show', [
            'category' => BlogCategoryDetailData::fromModel($category, $this->storage),
            'canUpdate' => ! $deleted && $actor->can(BlogCategoryPermissions::Update),
            'canDelete' => ! $deleted && $actor->can(BlogCategoryPermissions::Delete),
            'canRestore' => $deleted && $actor->can(BlogCategoryPermissions::Restore),
        ]);
    }

    public function edit(Request $request, string $uuid): InertiaResponse
    {
        $category = $this->query->findByUuid($uuid) ?? abort(404);

        return inertia('BlogCategories/Edit', [
            'category' => BlogCategoryDetailData::fromModel($category, $this->storage),
        ]);
    }

    public function store(StoreBlogCategoryRequest $request): RedirectResponse
    {
        $category = $this->save->execute(null, $request->validated(), (int) $this->actor($request)->id);
        $category->load('user:id,uuid,first_name,last_name');

        return to_route('blog-categories.show', ['uuid' => $category->uuid])
            ->with('status', 'Blog category created.');
    }

    public function update(UpdateBlogCategoryRequest $request, string $uuid): RedirectResponse
    {
        $category = $this->query->findByUuid($uuid) ?? abort(404);
        $saved = $this->save->execute($category, $request->validated(), (int) $category->user_id);
        $saved->load('user:id,uuid,first_name,last_name');

        return to_route('blog-categories.show', ['uuid' => $saved->uuid])
            ->with('status', 'Blog category updated.');
    }

    public function destroy(DeleteBlogCategoryRequest $request, string $uuid): RedirectResponse
    {
        $this->delete->execute($uuid, $this->actor($request));

        return back()->with('status', 'Blog category deleted.');
    }

    public function restore(RestoreBlogCategoryRequest $request, string $uuid): RedirectResponse
    {
        $this->restore->execute($uuid, $this->actor($request));

        /*
         * `back()`, not the detail page: the row action lives in the list too,
         * and a redirect to `show` dropped the active filter, page and scroll
         * after every single-row restore. Delete and bulk restore already
         * answer `back()`; the detail page still lands on itself because it is
         * the referrer.
         */
        return back()->with('status', 'Blog category restored.');
    }

    public function bulkDelete(BulkDeleteBlogCategoriesRequest $request): RedirectResponse
    {
        $uuids = BulkUuidsData::from($request->validated())->uuids;
        $affected = $this->bulkDelete->execute($uuids, $this->actor($request));

        return back()->with('status', $this->summary($affected, 'category deleted', 'categories deleted'));
    }

    public function bulkRestore(BulkRestoreBlogCategoriesRequest $request): RedirectResponse
    {
        $uuids = BulkUuidsData::from($request->validated())->uuids;
        $affected = $this->bulkRestore->execute($uuids, $this->actor($request));

        return back()->with('status', $this->summary($affected, 'category restored', 'categories restored'));
    }

    /** @return array<string, bool> */
    private function abilities(User $actor): array
    {
        return [
            'canCreate' => $actor->can(BlogCategoryPermissions::Create),
            'canView' => $actor->can(BlogCategoryPermissions::View),
            'canUpdate' => $actor->can(BlogCategoryPermissions::Update),
            'canDelete' => $actor->can(BlogCategoryPermissions::Delete),
            'canRestore' => $actor->can(BlogCategoryPermissions::Restore),
            'canBulkDelete' => $actor->can(BlogCategoryPermissions::BulkDelete),
            'canBulkRestore' => $actor->can(BlogCategoryPermissions::BulkRestore),
            'canExport' => $actor->can(BlogCategoryPermissions::ViewAny)
                && $actor->can(BlogCategoryPermissions::Export),
        ];
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function summary(int $affected, string $singular, string $plural): string
    {
        return $affected.' '.($affected === 1 ? $singular : $plural).'.';
    }
}
