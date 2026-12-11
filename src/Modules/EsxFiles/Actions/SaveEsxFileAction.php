<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\EsxFiles\Models\EsxFile;
use Modules\EsxFiles\Support\EsxFileStorage;
use Throwable;

/**
 * The only create and update path. The object is written before the transaction,
 * so no storage call holds a row lock; it is removed again if the write fails,
 * and a replaced one is removed only after the commit.
 */
final readonly class SaveEsxFileAction
{
    public function __construct(private EsxFileStorage $files) {}

    /**
     * @param array<string, mixed> $attributes validated input
     * @param UploadedFile|null $upload required on create, replaces the file on update
     * @param string|null $uuid the file to update, null to create one
     */
    public function execute(User $actor, array $attributes, ?UploadedFile $upload, ?string $uuid = null): EsxFile
    {
        // Before anything is uploaded. Ownership never changes, so this cannot go stale.
        $current = $uuid === null ? null : EsxFile::query()->findManageableBy($actor, $uuid);
        $stored = $upload === null ? null : $this->files->store($upload);
        $size = $upload === null ? null : (int) $upload->getSize();

        try {
            // Built inside the closure: a deadlock retry must not reuse a model
            // that already believes it was written.
            [$file, $replaced] = DB::transaction(
                function () use ($actor, $attributes, $current, $stored, $size): array {
                    $file = $current === null
                        ? new EsxFile
                        : EsxFile::query()->lockForUpdate()->findOrFail($current->getKey());
                    $replaced = null;

                    $file->fill($attributes);

                    // Server-owned columns: never mass assignable, never read from the payload.
                    if ($current === null) {
                        $file->uploaded_by = (int) $actor->id;
                    }

                    if ($stored !== null) {
                        $replaced = $current === null ? null : $file->file_path;
                        $file->file_path = $stored;
                        $file->file_size = (int) $size;
                    }

                    $file->save();

                    return [$file, $replaced];
                },
                attempts: 3,
            );
        } catch (Throwable $exception) {
            if ($stored !== null) {
                $this->files->forget($stored);
            }

            throw $exception;
        }

        if ($replaced !== null) {
            $this->files->forget($replaced);
        }

        return $file;
    }
}
