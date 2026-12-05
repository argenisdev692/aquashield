<?php

declare(strict_types=1);

namespace Modules\Zones\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Zones\Data\ZoneCollectionData;
use Modules\Zones\Data\ZoneDetailData;
use Modules\Zones\Data\ZoneFilterData;
use Modules\Zones\Http\Requests\BulkDeleteZonesRequest;
use Modules\Zones\Http\Requests\BulkRestoreZonesRequest;
use Modules\Zones\Http\Requests\StoreZoneRequest;
use Modules\Zones\Http\Requests\UpdateZoneRequest;
use Modules\Zones\Models\Zone;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the zone catalogue. */
final readonly class ZoneController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = ZoneFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = Zone::query()
            ->matching($filters)
            ->ofType($filters->zoneType)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Zones/Index', [
            'zones' => ZoneCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateZone->value),
            'canView' => $actor->can(Permission::ViewZone->value),
            'canUpdate' => $actor->can(Permission::UpdateZone->value),
            'canDelete' => $actor->can(Permission::DeleteZone->value),
            'canRestore' => $actor->can(Permission::RestoreZone->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteZone->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreZone->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(Zone::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('Zones/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $zone = Zone::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $zone->deleted_at !== null;

        return inertia('Zones/Show', [
            'zone' => ZoneDetailData::fromModel($zone),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateZone->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteZone->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreZone->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $zone = Zone::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('Zones/Edit', [
            'zone' => ZoneDetailData::fromModel($zone),
        ]);
    }

    public function store(StoreZoneRequest $request): RedirectResponse
    {
        $zone = new Zone;
        // Server-owned: never mass assignable, never read from the payload.
        $zone->user_id = (int) $this->actor($request)->id;
        $zone->saveUnique($request->validated());

        return to_route('zones.show', ['uuid' => $zone->uuid])
            ->with('status', 'Zone created.');
    }

    public function update(UpdateZoneRequest $request, string $uuid): RedirectResponse
    {
        $zone = Zone::query()->where('uuid', $uuid)->firstOrFail();
        $zone->saveUnique($request->validated());

        return to_route('zones.show', ['uuid' => $zone->uuid])
            ->with('status', 'Zone updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (Zone::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Zone deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (Zone::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Zone restored.');
    }

    public function bulkDelete(BulkDeleteZonesRequest $request): RedirectResponse
    {
        $affected = Zone::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreZonesRequest $request): RedirectResponse
    {
        $affected = Zone::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'zone' : 'zones').' '.$verb.'.';
    }
}
