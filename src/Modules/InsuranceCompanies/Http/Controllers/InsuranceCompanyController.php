<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\InsuranceCompanies\Data\InsuranceCompanyCollectionData;
use Modules\InsuranceCompanies\Data\InsuranceCompanyDetailData;
use Modules\InsuranceCompanies\Data\InsuranceCompanyFilterData;
use Modules\InsuranceCompanies\Http\Requests\BulkDeleteInsuranceCompaniesRequest;
use Modules\InsuranceCompanies\Http\Requests\BulkRestoreInsuranceCompaniesRequest;
use Modules\InsuranceCompanies\Http\Requests\StoreInsuranceCompanyRequest;
use Modules\InsuranceCompanies\Http\Requests\UpdateInsuranceCompanyRequest;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the insurance company catalogue. */
final readonly class InsuranceCompanyController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = InsuranceCompanyFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = InsuranceCompany::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('InsuranceCompanies/Index', [
            'companies' => InsuranceCompanyCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateInsuranceCompany->value),
            'canView' => $actor->can(Permission::ViewInsuranceCompany->value),
            'canUpdate' => $actor->can(Permission::UpdateInsuranceCompany->value),
            'canDelete' => $actor->can(Permission::DeleteInsuranceCompany->value),
            'canRestore' => $actor->can(Permission::RestoreInsuranceCompany->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteInsuranceCompany->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreInsuranceCompany->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(InsuranceCompany::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('InsuranceCompanies/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $insuranceCompany = InsuranceCompany::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $insuranceCompany->deleted_at !== null;

        return inertia('InsuranceCompanies/Show', [
            'company' => InsuranceCompanyDetailData::fromModel($insuranceCompany),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateInsuranceCompany->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteInsuranceCompany->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreInsuranceCompany->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $insuranceCompany = InsuranceCompany::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('InsuranceCompanies/Edit', [
            'company' => InsuranceCompanyDetailData::fromModel($insuranceCompany),
        ]);
    }

    public function store(StoreInsuranceCompanyRequest $request): RedirectResponse
    {
        $insuranceCompany = new InsuranceCompany;
        // Server-owned: never mass assignable, never read from the payload.
        $insuranceCompany->user_id = (int) $this->actor($request)->id;
        $insuranceCompany->saveUnique($request->validated());

        return to_route('insurance-companies.show', ['uuid' => $insuranceCompany->uuid])
            ->with('status', 'Insurance company created.');
    }

    public function update(UpdateInsuranceCompanyRequest $request, string $uuid): RedirectResponse
    {
        $insuranceCompany = InsuranceCompany::query()->where('uuid', $uuid)->firstOrFail();
        $insuranceCompany->saveUnique($request->validated());

        return to_route('insurance-companies.show', ['uuid' => $insuranceCompany->uuid])
            ->with('status', 'Insurance company updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (InsuranceCompany::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Insurance company deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (InsuranceCompany::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Insurance company restored.');
    }

    public function bulkDelete(BulkDeleteInsuranceCompaniesRequest $request): RedirectResponse
    {
        $affected = InsuranceCompany::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreInsuranceCompaniesRequest $request): RedirectResponse
    {
        $affected = InsuranceCompany::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'insurance company' : 'insurance companies').' '.$verb.'.';
    }
}
