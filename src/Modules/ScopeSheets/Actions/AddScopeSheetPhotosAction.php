<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetPresentation;
use Modules\ScopeSheets\Support\PhotoAlbum;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;
use Throwable;

/** Adds photos at the end of an album. */
final readonly class AddScopeSheetPhotosAction
{
    public function __construct(
        private ScopeSheetWorkspace $workspace,
        private ScopeSheetPhotoStorage $storage,
    ) {}

    /**
     * @param list<UploadedFile> $files
     *
     * @throws ValidationException
     */
    public function execute(User $actor, string $claimUuid, PhotoAlbum $album, array $files): ScopeSheet
    {
        // Access and room are settled before the slow part, and room again under the lock.
        $sheet = $this->workspace->find($actor, $claimUuid);
        $album->assertRoomFor($sheet, count($files));
        $paths = $this->storage->storeAll($sheet->uuid, $files);

        try {
            return $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $locked) use ($album, $paths): void {
                $album->assertRoomFor($locked, count($paths));
                $photos = $album->photos($locked);
                $position = (int) $photos->max('photo_order');

                foreach ($paths as $path) {
                    $photo = $photos->make();
                    $photo->photo_path = $path;
                    $photo->photo_order = ++$position;

                    if ($photo instanceof ScopeSheetPresentation && $album->type !== null) {
                        $photo->photo_type = $album->type;
                    }

                    $photo->save();
                }
            });
        } catch (Throwable $exception) {
            $this->storage->forget($paths);

            throw $exception;
        }
    }
}
