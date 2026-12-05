<?php

declare(strict_types=1);

namespace Modules\Zones\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Zones\Data\ZoneCollectionData;
use Modules\Zones\Data\ZoneDetailData;
use Modules\Zones\Data\ZoneFilterData;
use Modules\Zones\Http\Requests\BulkDeleteZonesRequest;
use Modules\Zones\Http\Requests\BulkRestoreZonesRequest;
use Modules\Zones\Http\Requests\StoreZoneRequest;
use Modules\Zones\Http\Requests\UpdateZoneRequest;
use Modules\Zones\Models\Zone;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Sanctum JSON surface of the zone catalogue. Same rules, data and permissions as the web. */
final readonly class ZoneController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a searchable column.')]
    #[Parameter('query', 'zone_type', type: 'string', description: 'interior, exterior or roof.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'zone_name', description: 'One of: zone_name, zone_type, code, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = ZoneFilterData::forTableQuery($request->query());

        $page = Zone::query()
            ->matching($filters)
            ->ofType($filters->zoneType)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(ZoneCollectionData::fromPaginator($page));
    }

    /** Is this name already used? */
    #[Parameter('query', 'field', type: 'string', description: 'name. Zones have no phone.')]
    #[Parameter('query', 'value', type: 'string')]
    #[Parameter('query', 'ignore_uuid', type: 'string', description: 'The record being edited.')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(Zone::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreZoneRequest $request): JsonResponse
    {
        $zone = new Zone;
        $actor = $request->user();
        // Server-owned: never mass assignable, never read from the payload.
        $zone->user_id = $actor instanceof User ? (int) $actor->id : null;
        $zone->saveUnique($request->validated());

        return response()->json($this->detail($zone->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Zone UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Zone UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateZoneRequest $request, string $uuid): JsonResponse
    {
        Zone::query()->where('uuid', $uuid)->firstOrFail()->saveUnique($request->validated());

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Zone UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(string $uuid): Response
    {
        if (Zone::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Zone UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function restore(string $uuid): JsonResponse
    {
        if (Zone::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteZonesRequest $request): JsonResponse
    {
        $affected = Zone::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreZonesRequest $request): JsonResponse
    {
        $affected = Zone::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): ZoneDetailData
    {
        return ZoneDetailData::fromModel(Zone::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
