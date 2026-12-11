<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\EsxFiles\Models\EsxFile;
use Shared\Domain\Ports\AuditPort;

/**
 * Replaces the set of public adjusters a file is shared with. Grants that stay
 * keep who made them. The file row is locked, so two edits cannot interleave.
 */
final readonly class SyncEsxFileAssignmentsAction
{
    public function __construct(private AuditPort $audit) {}

    /** @param array<int, string> $adjusterUuids the full set wanted; empty unassigns everybody */
    public function execute(User $actor, string $uuid, array $adjusterUuids): EsxFile
    {
        $target = EsxFile::query()->findManageableBy($actor, $uuid);

        DB::transaction(function () use ($actor, $target, $adjusterUuids): void {
            $file = EsxFile::query()->lockForUpdate()->findOrFail($target->getKey());

            $current = $file->assignees()->get(['users.id', 'users.uuid'])->pluck('id', 'uuid');
            $added = array_values(array_diff($adjusterUuids, $current->keys()->all()));
            $removed = $current->except($adjusterUuids);

            // Only new grants must go to an active adjuster, held until the commit.
            $addedIds = User::query()->publicAdjusters()->whereIn('uuid', $added)->sharedLock()->pluck('id');

            if ($addedIds->count() !== count($added)) {
                throw ValidationException::withMessages(['public_adjuster_uuids' => 'A selected public adjuster is not available.']);
            }

            if ($added === [] && $removed->isEmpty()) {
                return;
            }

            $file->assignees()->attach($addedIds->all(), ['assigned_by' => $actor->id]);
            $file->assignees()->detach($removed->values()->all());
            $file->touch();

            $this->audit->log(
                'esx_file.assignments_changed',
                $file,
                ['added' => $added, 'removed' => $removed->keys()->all()],
                $actor,
                'esx-files',
            );
        }, attempts: 3);

        return EsxFile::query()->findByUuid($uuid);
    }
}
