<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\EsxFiles\Actions\IssueEsxFileDownloadAction;
use Modules\EsxFiles\Actions\SaveEsxFileAction;
use Modules\EsxFiles\Actions\SyncEsxFileAssignmentsAction;
use Modules\EsxFiles\Data\EsxFileCollectionData;
use Modules\EsxFiles\Data\EsxFileDetailData;
use Modules\EsxFiles\Data\EsxFileFilterData;
use Modules\EsxFiles\Http\Requests\BulkDeleteEsxFilesRequest;
use Modules\EsxFiles\Http\Requests\BulkRestoreEsxFilesRequest;
use Modules\EsxFiles\Http\Requests\StoreEsxFileRequest;
use Modules\EsxFiles\Http\Requests\SyncEsxFileAssignmentsRequest;
use Modules\EsxFiles\Http\Requests\UpdateEsxFileRequest;
use Modules\EsxFiles\Models\EsxFile;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;

/** Sanctum JSON surface of the ESX files. Same rules, data and permissions as the web. */
final readonly class EsxFileController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match the file name.')]
    #[Parameter('query', 'uploaded_by', type: 'string', format: 'uuid', description: 'Uploader user UUID.')]
    #[Parameter('query', 'public_adjuster', type: 'string', format: 'uuid', description: 'Public adjuster the file is shared with, by user UUID. Without ASSIGN_ESX_FILE it only searches your own files.')]
    #[Parameter('query', 'date_from', type: 'string', format: 'date', description: 'Created on or after this UTC day.')]
    #[Parameter('query', 'date_to', type: 'string', format: 'date', description: 'Created on or before this UTC day.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false, description: 'Only your deleted files, ready to restore.')]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at', description: 'One of: created_at, updated_at, file_name, file_size; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $filters = EsxFileFilterData::forTableQuery($request->query());

        $page = EsxFile::query()
            ->listFor($actor, $filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(EsxFileCollectionData::fromPaginator($page, $actor));
    }

    /** Upload an estimate as `multipart/form-data`: `file` (.esx, up to 100 MB) and an optional `file_name`. */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not an ESX estimate, or invalid input', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreEsxFileRequest $request, SaveEsxFileAction $save): JsonResponse
    {
        $actor = $this->actor($request);
        $file = $save->execute($actor, $request->fields(), $request->esxFile());

        return response()->json(EsxFileDetailData::fromModel($this->reload($file), $actor), 201);
    }

    #[PathParameter('uuid', description: 'ESX file UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);

        return response()->json(EsxFileDetailData::fromModel(
            EsxFile::query()->findVisibleTo($actor, $uuid, withTrashed: true),
            $actor,
        ));
    }

    /** Rename and/or replace the file. Only its uploader, or a manager, may. */
    #[PathParameter('uuid', description: 'ESX file UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not an ESX estimate, or invalid input', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateEsxFileRequest $request, SaveEsxFileAction $save, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);
        $file = $save->execute($actor, $request->fields(), $request->esxFile(), $uuid);

        return response()->json(EsxFileDetailData::fromModel($this->reload($file), $actor));
    }

    /** A signed link to the file, valid for 5 minutes. Opening it saves the file. */
    #[PathParameter('uuid', description: 'ESX file UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function download(Request $request, IssueEsxFileDownloadAction $issue, string $uuid): JsonResponse
    {
        return response()->json($issue->execute($this->actor($request), $uuid));
    }

    /** Replaces the public adjusters the file is shared with. An empty list unshares it. */
    #[PathParameter('uuid', description: 'ESX file UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Unknown or unavailable public adjuster', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function assign(SyncEsxFileAssignmentsRequest $request, SyncEsxFileAssignmentsAction $sync, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);

        return response()->json(EsxFileDetailData::fromModel(
            $sync->execute($actor, $uuid, $request->adjusterUuids()),
            $actor,
        ));
    }

    #[PathParameter('uuid', description: 'ESX file UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(Request $request, string $uuid): Response
    {
        EsxFile::query()->findManageableBy($this->actor($request), $uuid)->delete();

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'ESX file UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found, or not deleted', type: 'array{message: string}')]
    public function restore(Request $request, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);
        $file = EsxFile::query()->findManageableBy($actor, $uuid, withTrashed: true);

        abort_unless($file->trashed(), 404);
        $file->restore();

        return response()->json(EsxFileDetailData::fromModel($file, $actor));
    }

    /** Files that are not yours to delete are skipped, not reported. */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteEsxFilesRequest $request): JsonResponse
    {
        $affected = EsxFile::query()->manageableBy($this->actor($request))->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreEsxFilesRequest $request): JsonResponse
    {
        $affected = EsxFile::query()->manageableBy($this->actor($request))->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** The saved row with the list relations the body needs. */
    private function reload(EsxFile $file): EsxFile
    {
        return EsxFile::query()->findByUuid($file->uuid, withTrashed: true);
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
