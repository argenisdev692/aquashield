<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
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
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Permission;

/** Inertia transport of the ESX files. Access is decided by the builder and the actions. */
final readonly class EsxFileController
{
    public function index(Request $request): InertiaResponse
    {
        $actor = $this->actor($request);
        $filters = EsxFileFilterData::forTableQuery($request->query());

        $page = EsxFile::query()
            ->listFor($actor, $filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('EsxFiles/Index', [
            'files' => EsxFileCollectionData::fromPaginator($page, $actor),
            'filters' => $filters,
            ...$this->adjusterOptions($actor),
            'canCreate' => $this->can($actor, Permission::CreateEsxFile),
            'canView' => $this->can($actor, Permission::ViewEsxFile),
            'canUpdate' => $this->can($actor, Permission::UpdateEsxFile),
            'canDelete' => $this->can($actor, Permission::DeleteEsxFile),
            'canRestore' => $this->can($actor, Permission::RestoreEsxFile),
            'canBulkDelete' => $this->can($actor, Permission::BulkDeleteEsxFile),
            'canBulkRestore' => $this->can($actor, Permission::BulkRestoreEsxFile),
            'canExport' => $this->can($actor, Permission::ExportEsxFile),
            'canAssign' => $this->can($actor, Permission::AssignEsxFile),
        ]);
    }

    public function create(): InertiaResponse
    {
        return inertia('EsxFiles/Create');
    }

    public function store(StoreEsxFileRequest $request, SaveEsxFileAction $save): RedirectResponse
    {
        $file = $save->execute($this->actor($request), $request->fields(), $request->esxFile());

        return to_route('esx-files.show', ['uuid' => $file->uuid])->with('status', 'ESX file uploaded.');
    }

    /** Includes deleted files, which only their owner may open and restore. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);
        $file = EsxFile::query()->findVisibleTo($actor, $uuid, withTrashed: true);
        $active = $file->deleted_at === null;
        $manageable = $file->isManageableBy($actor);
        $canAssign = $active && $manageable && $this->can($actor, Permission::AssignEsxFile);

        return inertia('EsxFiles/Show', [
            'file' => EsxFileDetailData::fromModel($file, $actor),
            'canUpdate' => $active && $manageable && $this->can($actor, Permission::UpdateEsxFile),
            'canDelete' => $active && $manageable && $this->can($actor, Permission::DeleteEsxFile),
            'canRestore' => ! $active && $manageable && $this->can($actor, Permission::RestoreEsxFile),
            'canAssign' => $canAssign,
            ...($canAssign ? $this->adjusterOptions($actor) : []),
        ]);
    }

    public function edit(Request $request, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);

        return inertia('EsxFiles/Edit', [
            'file' => EsxFileDetailData::fromModel(EsxFile::query()->findManageableBy($actor, $uuid), $actor),
        ]);
    }

    public function update(UpdateEsxFileRequest $request, SaveEsxFileAction $save, string $uuid): RedirectResponse
    {
        $file = $save->execute($this->actor($request), $request->fields(), $request->esxFile(), $uuid);

        return to_route('esx-files.show', ['uuid' => $file->uuid])->with('status', 'ESX file updated.');
    }

    /** Sends the browser to a signed link that stops working after five minutes. */
    public function download(Request $request, IssueEsxFileDownloadAction $issue, string $uuid): RedirectResponse
    {
        return redirect()->away($issue->execute($this->actor($request), $uuid)->url);
    }

    public function assign(SyncEsxFileAssignmentsRequest $request, SyncEsxFileAssignmentsAction $sync, string $uuid): RedirectResponse
    {
        $sync->execute($this->actor($request), $uuid, $request->adjusterUuids());

        return back()->with('status', 'Public adjusters updated.');
    }

    public function destroy(Request $request, string $uuid): RedirectResponse
    {
        EsxFile::query()->findManageableBy($this->actor($request), $uuid)->delete();

        return back()->with('status', 'ESX file deleted.');
    }

    public function restore(Request $request, string $uuid): RedirectResponse
    {
        $file = EsxFile::query()->findManageableBy($this->actor($request), $uuid, withTrashed: true);

        abort_unless($file->trashed(), 404);
        $file->restore();

        return back()->with('status', 'ESX file restored.');
    }

    public function bulkDelete(BulkDeleteEsxFilesRequest $request): RedirectResponse
    {
        $affected = EsxFile::query()->manageableBy($this->actor($request))->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreEsxFilesRequest $request): RedirectResponse
    {
        $affected = EsxFile::query()->manageableBy($this->actor($request))->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    /**
     * Only for those who assign: an adjuster must not get the list of the others.
     *
     * @return array{publicAdjusters?: list<SelectOptionData>}
     */
    private function adjusterOptions(User $actor): array
    {
        if (! $this->can($actor, Permission::AssignEsxFile)) {
            return [];
        }

        return ['publicAdjusters' => array_values(
            User::query()
                ->publicAdjusters()
                ->orderBy('first_name')
                ->get(['id', 'uuid', 'first_name', 'last_name'])
                ->map(static fn (User $user): SelectOptionData => new SelectOptionData($user->uuid, $user->name))
                ->all(),
        )];
    }

    private function can(User $actor, Permission $permission): bool
    {
        return $actor->can($permission->value);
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
        return $affected.' ESX file'.($affected === 1 ? '' : 's').' '.$verb.'.';
    }
}
