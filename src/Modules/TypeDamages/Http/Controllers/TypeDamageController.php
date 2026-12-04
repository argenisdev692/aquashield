<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\TypeDamages\Data\TypeDamageCollectionData;
use Modules\TypeDamages\Data\TypeDamageDetailData;
use Modules\TypeDamages\Data\TypeDamageFilterData;
use Modules\TypeDamages\Http\Requests\BulkDeleteTypeDamagesRequest;
use Modules\TypeDamages\Http\Requests\BulkRestoreTypeDamagesRequest;
use Modules\TypeDamages\Http\Requests\StoreTypeDamageRequest;
use Modules\TypeDamages\Http\Requests\UpdateTypeDamageRequest;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the type of damage catalogue. */
final readonly class TypeDamageController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = TypeDamageFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = TypeDamage::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('TypeDamages/Index', [
            'typeDamages' => TypeDamageCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateTypeDamage->value),
            'canView' => $actor->can(Permission::ViewTypeDamage->value),
            'canUpdate' => $actor->can(Permission::UpdateTypeDamage->value),
            'canDelete' => $actor->can(Permission::DeleteTypeDamage->value),
            'canRestore' => $actor->can(Permission::RestoreTypeDamage->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteTypeDamage->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreTypeDamage->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(TypeDamage::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('TypeDamages/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $typeDamage = TypeDamage::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $typeDamage->deleted_at !== null;

        return inertia('TypeDamages/Show', [
            'typeDamage' => TypeDamageDetailData::fromModel($typeDamage),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateTypeDamage->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteTypeDamage->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreTypeDamage->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $typeDamage = TypeDamage::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('TypeDamages/Edit', [
            'typeDamage' => TypeDamageDetailData::fromModel($typeDamage),
        ]);
    }

    public function store(StoreTypeDamageRequest $request): RedirectResponse
    {
        $typeDamage = new TypeDamage;
        $typeDamage->saveUnique($request->validated());

        return to_route('type-damages.show', ['uuid' => $typeDamage->uuid])
            ->with('status', 'Type of damage created.');
    }

    public function update(UpdateTypeDamageRequest $request, string $uuid): RedirectResponse
    {
        $typeDamage = TypeDamage::query()->where('uuid', $uuid)->firstOrFail();
        $typeDamage->saveUnique($request->validated());

        return to_route('type-damages.show', ['uuid' => $typeDamage->uuid])
            ->with('status', 'Type of damage updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (TypeDamage::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Type of damage deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (TypeDamage::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Type of damage restored.');
    }

    public function bulkDelete(BulkDeleteTypeDamagesRequest $request): RedirectResponse
    {
        $affected = TypeDamage::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreTypeDamagesRequest $request): RedirectResponse
    {
        $affected = TypeDamage::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'type of damage' : 'types of damage').' '.$verb.'.';
    }
}
