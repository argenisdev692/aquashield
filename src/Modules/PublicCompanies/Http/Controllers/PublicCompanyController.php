<?php

declare(strict_types=1);

namespace Modules\PublicCompanies\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\PublicCompanies\Data\PublicCompanyCollectionData;
use Modules\PublicCompanies\Data\PublicCompanyDetailData;
use Modules\PublicCompanies\Data\PublicCompanyFilterData;
use Modules\PublicCompanies\Http\Requests\BulkDeletePublicCompaniesRequest;
use Modules\PublicCompanies\Http\Requests\BulkRestorePublicCompaniesRequest;
use Modules\PublicCompanies\Http\Requests\StorePublicCompanyRequest;
use Modules\PublicCompanies\Http\Requests\UpdatePublicCompanyRequest;
use Modules\PublicCompanies\Models\PublicCompany;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the public company catalogue. */
final readonly class PublicCompanyController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = PublicCompanyFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = PublicCompany::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('PublicCompanies/Index', [
            'publicCompanies' => PublicCompanyCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreatePublicCompany->value),
            'canView' => $actor->can(Permission::ViewPublicCompany->value),
            'canUpdate' => $actor->can(Permission::UpdatePublicCompany->value),
            'canDelete' => $actor->can(Permission::DeletePublicCompany->value),
            'canRestore' => $actor->can(Permission::RestorePublicCompany->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeletePublicCompany->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestorePublicCompany->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(PublicCompany::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('PublicCompanies/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $publicCompany = PublicCompany::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $publicCompany->deleted_at !== null;

        return inertia('PublicCompanies/Show', [
            'publicCompany' => PublicCompanyDetailData::fromModel($publicCompany),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdatePublicCompany->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeletePublicCompany->value),
            'canRestore' => $deleted && $actor->can(Permission::RestorePublicCompany->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $publicCompany = PublicCompany::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('PublicCompanies/Edit', [
            'publicCompany' => PublicCompanyDetailData::fromModel($publicCompany),
        ]);
    }

    public function store(StorePublicCompanyRequest $request): RedirectResponse
    {
        $publicCompany = new PublicCompany;
        // Server-owned: never mass assignable, never read from the payload.
        $publicCompany->user_id = (int) $this->actor($request)->id;
        $publicCompany->saveUnique($request->validated());

        return to_route('public-companies.show', ['uuid' => $publicCompany->uuid])
            ->with('status', 'Public company created.');
    }

    public function update(UpdatePublicCompanyRequest $request, string $uuid): RedirectResponse
    {
        $publicCompany = PublicCompany::query()->where('uuid', $uuid)->firstOrFail();
        $publicCompany->saveUnique($request->validated());

        return to_route('public-companies.show', ['uuid' => $publicCompany->uuid])
            ->with('status', 'Public company updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (PublicCompany::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Public company deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (PublicCompany::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Public company restored.');
    }

    public function bulkDelete(BulkDeletePublicCompaniesRequest $request): RedirectResponse
    {
        $affected = PublicCompany::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestorePublicCompaniesRequest $request): RedirectResponse
    {
        $affected = PublicCompany::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'public company' : 'public companies').' '.$verb.'.';
    }
}
