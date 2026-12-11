<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Data;

use App\Models\User;
use Modules\EsxFiles\Models\EsxFile;
use Shared\Application\DTOs\SelectOptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One estimate as one user sees it. The object key and numeric ids are never part of it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class EsxFileData extends Data
{
    /** @param list<SelectOptionData>|null $assignees null when the user may not know them */
    public function __construct(
        public string $uuid,
        public string $fileName,
        public int $fileSize,
        public ?SelectOptionData $uploader,
        public ?array $assignees,
        public bool $canManage,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** Needs the list relations loaded: see `EsxFileBuilder::withListRelations()`. */
    public static function fromModel(EsxFile $file, User $actor): self
    {
        $uploader = $file->uploader;

        return new self(
            uuid: $file->uuid,
            fileName: $file->file_name,
            fileSize: $file->file_size,
            uploader: $uploader === null ? null : new SelectOptionData($uploader->uuid, $uploader->name),
            assignees: $file->assigneesVisibleTo($actor)
                ? array_values($file->assignees
                    ->map(static fn (User $user): SelectOptionData => new SelectOptionData($user->uuid, $user->name))
                    ->all())
                : null,
            canManage: $file->isManageableBy($actor),
            createdAt: $file->created_at?->toIso8601String(),
            updatedAt: $file->updated_at?->toIso8601String(),
            deletedAt: $file->deleted_at?->toIso8601String(),
        );
    }
}
