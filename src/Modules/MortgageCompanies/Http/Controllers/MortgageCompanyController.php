<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\MortgageCompanies\Data\MortgageCompanyCollectionData;
use Modules\MortgageCompanies\Data\MortgageCompanyDetailData;
use Modules\MortgageCompanies\Data\MortgageCompanyFilterData;
use Modules\MortgageCompanies\Http\Requests\BulkDeleteMortgageCompaniesRequest;
use Modules\MortgageCompanies\Http\Requests\BulkRestoreMortgageCompaniesRequest;
use Modules\MortgageCompanies\Http\Requests\StoreMortgageCompanyRequest;
use Modules\MortgageCompanies\Http\Requests\UpdateMortgageCompanyRequest;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the mortgage company catalogue. */
final readonly class MortgageCompanyController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = MortgageCompanyFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = MortgageCompany::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('MortgageCompanies/Index', [
            'mortgageCompanies' => MortgageCompanyCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateMortgageCompany->value),
            'canView' => $actor->can(Permission::ViewMortgageCompany->value),
            'canUpdate' => $actor->can(Permission::UpdateMortgageCompany->value),
            'canDelete' => $actor->can(Permission::DeleteMortgageCompany->value),
            'canRestore' => $actor->can(Permission::RestoreMortgageCompany->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteMortgageCompany->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreMortgageCompany->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(MortgageCompany::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('MortgageCompanies/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $mortgageCompany = MortgageCompany::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $mortgageCompany->deleted_at !== null;

        return inertia('MortgageCompanies/Show', [
            'mortgageCompany' => MortgageCompanyDetailData::fromModel($mortgageCompany),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateMortgageCompany->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteMortgageCompany->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreMortgageCompany->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $mortgageCompany = MortgageCompany::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('MortgageCompanies/Edit', [
            'mortgageCompany' => MortgageCompanyDetailData::fromModel($mortgageCompany),
        ]);
    }

    public function store(StoreMortgageCompanyRequest $request): RedirectResponse
    {
        $mortgageCompany = new MortgageCompany;
        // Server-owned: never mass assignable, never read from the payload.
        $mortgageCompany->user_id = (int) $this->actor($request)->id;
        $mortgageCompany->saveUnique($request->validated());

        return to_route('mortgage-companies.show', ['uuid' => $mortgageCompany->uuid])
            ->with('status', 'Mortgage company created.');
    }

    public function update(UpdateMortgageCompanyRequest $request, string $uuid): RedirectResponse
    {
        $mortgageCompany = MortgageCompany::query()->where('uuid', $uuid)->firstOrFail();
        $mortgageCompany->saveUnique($request->validated());

        return to_route('mortgage-companies.show', ['uuid' => $mortgageCompany->uuid])
            ->with('status', 'Mortgage company updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (MortgageCompany::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Mortgage company deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (MortgageCompany::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Mortgage company restored.');
    }

    public function bulkDelete(BulkDeleteMortgageCompaniesRequest $request): RedirectResponse
    {
        $affected = MortgageCompany::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreMortgageCompaniesRequest $request): RedirectResponse
    {
        $affected = MortgageCompany::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'mortgage company' : 'mortgage companies').' '.$verb.'.';
    }
}
