<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Portfolios\Actions\RestorePortfoliosAction;
use Modules\Portfolios\Actions\SavePortfolioAction;
use Modules\Portfolios\Data\PortfolioCollectionData;
use Modules\Portfolios\Data\PortfolioDetailData;
use Modules\Portfolios\Data\PortfolioFilterData;
use Modules\Portfolios\Enums\PortfolioStatus;
use Modules\Portfolios\Http\Requests\BulkDeletePortfoliosRequest;
use Modules\Portfolios\Http\Requests\BulkRestorePortfoliosRequest;
use Modules\Portfolios\Http\Requests\StorePortfolioRequest;
use Modules\Portfolios\Http\Requests\UpdatePortfolioRequest;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Domain\Ports\StoragePort;

/** Inertia transport for portfolios. */
final readonly class PortfolioController
{
    public function index(Request $request, StoragePort $storage): InertiaResponse
    {
        $filters = PortfolioFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = Portfolio::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Portfolios/Index', [
            'portfolios' => PortfolioCollectionData::fromPaginator($page, $storage),
            'filters' => $filters,
            'projectTypes' => ProjectType::options(),
            'statuses' => PortfolioStatus::options(),
            'canCreate' => $actor->can(Permission::CreatePortfolio->value),
            'canView' => $actor->can(Permission::ViewPortfolio->value),
            'canUpdate' => $actor->can(Permission::UpdatePortfolio->value),
            'canDelete' => $actor->can(Permission::DeletePortfolio->value),
            'canRestore' => $actor->can(Permission::RestorePortfolio->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeletePortfolio->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestorePortfolio->value),
        ]);
    }

    public function create(): InertiaResponse
    {
        return inertia('Portfolios/Create', [
            'projectTypes' => ProjectType::options(),
            'statuses' => PortfolioStatus::options(),
        ]);
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, StoragePort $storage, string $uuid): InertiaResponse
    {
        $portfolio = Portfolio::query()
            ->withDetailRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $portfolio->deleted_at !== null;

        return inertia('Portfolios/Show', [
            'portfolio' => PortfolioDetailData::fromModel($portfolio, $storage),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdatePortfolio->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeletePortfolio->value),
            'canRestore' => $deleted && $actor->can(Permission::RestorePortfolio->value),
        ]);
    }

    public function edit(StoragePort $storage, string $uuid): InertiaResponse
    {
        $portfolio = Portfolio::query()->withDetailRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('Portfolios/Edit', [
            'portfolio' => PortfolioDetailData::fromModel($portfolio, $storage),
            'projectTypes' => ProjectType::options(),
            'statuses' => PortfolioStatus::options(),
        ]);
    }

    public function store(StorePortfolioRequest $request, SavePortfolioAction $save): RedirectResponse
    {
        $portfolio = $save->execute(
            $request->portfolioInput(),
            $this->actor($request)->id,
            images: $request->uploadedImages(),
        );

        return to_route('portfolios.show', ['uuid' => $portfolio->uuid])->with('status', 'Portfolio created.');
    }

    public function update(UpdatePortfolioRequest $request, SavePortfolioAction $save, string $uuid): RedirectResponse
    {
        $portfolio = $save->execute($request->validated(), $this->actor($request)->id, $uuid);

        return to_route('portfolios.show', ['uuid' => $portfolio->uuid])->with('status', 'Portfolio updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (Portfolio::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Portfolio deleted.');
    }

    public function restore(RestorePortfoliosAction $restore, string $uuid): RedirectResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Portfolio restored.');
    }

    public function bulkDelete(BulkDeletePortfoliosRequest $request): RedirectResponse
    {
        $affected = Portfolio::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestorePortfoliosRequest $request, RestorePortfoliosAction $restore): RedirectResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function summary(int $affected, string $verb): string
    {
        return $affected.' '.($affected === 1 ? 'portfolio' : 'portfolios').' '.$verb.'.';
    }
}
