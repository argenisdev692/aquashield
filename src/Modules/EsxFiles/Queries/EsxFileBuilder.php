<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Queries;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\EsxFiles\Data\EsxFileFilterData;
use Modules\EsxFiles\Models\EsxFile;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * Every read and bulk write of ESX files, with the ownership scope in one place.
 *
 * @extends Builder<EsxFile>
 */
final class EsxFileBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    private const array LIST_RELATIONS = [
        'uploader:id,uuid,first_name,last_name',
        'assignees:id,uuid,first_name,last_name',
    ];

    /** Own files, plus the active ones shared with the user. */
    public function visibleTo(User $actor): static
    {
        $ownerId = EsxFile::restrictedOwnerId($actor);

        if ($ownerId === null) {
            return $this;
        }

        return $this->where(function (Builder $visible) use ($ownerId): void {
            $visible->where($this->qualifyColumn('uploaded_by'), $ownerId)
                ->orWhere(function (Builder $shared) use ($ownerId): void {
                    $shared->whereNull($this->qualifyColumn('deleted_at'))
                        ->whereHas('assignees', static function (Builder $assignee) use ($ownerId): void {
                            $assignee->whereKey($ownerId);
                        });
                });
        });
    }

    public function manageableBy(User $actor): static
    {
        $ownerId = EsxFile::restrictedOwnerId($actor);

        if ($ownerId !== null) {
            $this->where($this->qualifyColumn('uploaded_by'), $ownerId);
        }

        return $this;
    }

    /** The list and export query. It applies the scope itself, so a caller cannot forget it. */
    public function listFor(User $actor, EsxFileFilterData $filters): static
    {
        $this->visibleTo($actor);

        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->uploadedBy !== null) {
            $this->whereIn('uploaded_by', User::query()->withTrashed()->where('uuid', $filters->uploadedBy)->select('id'));
        }

        if ($filters->publicAdjuster !== null) {
            $this->assignedTo($actor, $filters->publicAdjuster);
        }

        // Whole UTC days, both ends included, as a half-open range so the index is usable.
        if ($filters->dateFrom !== null) {
            $this->where('created_at', '>=', CarbonImmutable::parse($filters->dateFrom, 'UTC')->startOfDay());
        }

        if ($filters->dateTo !== null) {
            $this->where('created_at', '<', CarbonImmutable::parse($filters->dateTo, 'UTC')->startOfDay()->addDay());
        }

        foreach (preg_split('/\s+/u', trim((string) $filters->search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            SearchPattern::apply($this, 'file_name', $word);
        }

        // The uuid breaks ties, so equal values never move between pages.
        $this->orderBy(ltrim($filters->sort, '-'), str_starts_with($filters->sort, '-') ? 'desc' : 'asc')
            ->orderBy('uuid');

        return $this;
    }

    /** One extra query per relation for the whole page, never one per row. */
    public function withListRelations(): static
    {
        return $this->with(self::LIST_RELATIONS);
    }

    /** @throws AuthorizationException when it exists but the user may not read it */
    public function findVisibleTo(User $actor, string $uuid, bool $withTrashed = false): EsxFile
    {
        $file = $this->findByUuid($uuid, $withTrashed);

        $readable = $file->newQuery()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->visibleTo($actor)
            ->whereKey($file->getKey())
            ->exists();

        if (! $readable) {
            throw new AuthorizationException;
        }

        return $file;
    }

    /** @throws AuthorizationException when it exists but the user may not change it */
    public function findManageableBy(User $actor, string $uuid, bool $withTrashed = false): EsxFile
    {
        $file = $this->findByUuid($uuid, $withTrashed);

        if (! $file->isManageableBy($actor)) {
            throw new AuthorizationException;
        }

        return $file;
    }

    public function findByUuid(string $uuid, bool $withTrashed = false): EsxFile
    {
        $query = clone $this;

        if ($withTrashed) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->withListRelations()->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Filtering by somebody else would reveal who a shared file is assigned to,
     * so without ASSIGN it only searches the user's own files.
     */
    private function assignedTo(User $actor, string $adjusterUuid): void
    {
        $this->whereHas('assignees', static function (Builder $assignee) use ($adjusterUuid): void {
            $assignee->where('users.uuid', $adjusterUuid);
        });

        if ($adjusterUuid !== $actor->uuid && ! $actor->can(Permission::AssignEsxFile->value)) {
            $this->manageableBy($actor);
        }
    }
}
