<?php

declare(strict_types=1);

namespace Modules\AllianceCompanies\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\AllianceCompanies\Data\AllianceCompanyCollectionData;
use Modules\AllianceCompanies\Data\AllianceCompanyDetailData;
use Modules\AllianceCompanies\Data\AllianceCompanyFilterData;
use Modules\AllianceCompanies\Http\Requests\BulkDeleteAllianceCompaniesRequest;
use Modules\AllianceCompanies\Http\Requests\BulkRestoreAllianceCompaniesRequest;
use Modules\AllianceCompanies\Http\Requests\StoreAllianceCompanyRequest;
use Modules\AllianceCompanies\Http\Requests\UpdateAllianceCompanyRequest;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the alliance company catalogue. */
final readonly class AllianceCompanyController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = AllianceCompanyFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = AllianceCompany::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('AllianceCompanies/Index', [
            'allianceCompanies' => AllianceCompanyCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateAllianceCompany->value),
            'canView' => $actor->can(Permission::ViewAllianceCompany->value),
            'canUpdate' => $actor->can(Permission::UpdateAllianceCompany->value),
            'canDelete' => $actor->can(Permission::DeleteAllianceCompany->value),
            'canRestore' => $actor->can(Permission::RestoreAllianceCompany->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteAllianceCompany->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreAllianceCompany->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(AllianceCompany::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('AllianceCompanies/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $allianceCompany = AllianceCompany::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $allianceCompany->deleted_at !== null;

        return inertia('AllianceCompanies/Show', [
            'allianceCompany' => AllianceCompanyDetailData::fromModel($allianceCompany),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateAllianceCompany->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteAllianceCompany->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreAllianceCompany->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $allianceCompany = AllianceCompany::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('AllianceCompanies/Edit', [
            'allianceCompany' => AllianceCompanyDetailData::fromModel($allianceCompany),
        ]);
    }

    public function store(StoreAllianceCompanyRequest $request): RedirectResponse
    {
        $allianceCompany = new AllianceCompany;
        // Server-owned: never mass assignable, never read from the payload.
        $allianceCompany->user_id = (int) $this->actor($request)->id;
        $allianceCompany->saveUnique($request->validated());

        return to_route('alliance-companies.show', ['uuid' => $allianceCompany->uuid])
            ->with('status', 'Alliance company created.');
    }

    public function update(UpdateAllianceCompanyRequest $request, string $uuid): RedirectResponse
    {
        $allianceCompany = AllianceCompany::query()->where('uuid', $uuid)->firstOrFail();
        $allianceCompany->saveUnique($request->validated());

        return to_route('alliance-companies.show', ['uuid' => $allianceCompany->uuid])
            ->with('status', 'Alliance company updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (AllianceCompany::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Alliance company deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (AllianceCompany::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Alliance company restored.');
    }

    public function bulkDelete(BulkDeleteAllianceCompaniesRequest $request): RedirectResponse
    {
        $affected = AllianceCompany::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreAllianceCompaniesRequest $request): RedirectResponse
    {
        $affected = AllianceCompany::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'alliance company' : 'alliance companies').' '.$verb.'.';
    }
}
