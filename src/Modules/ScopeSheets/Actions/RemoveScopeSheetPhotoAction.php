<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\Ordering;
use Modules\ScopeSheets\Support\PhotoAlbum;
use Modules\ScopeSheets\Support\ScopeSheetPhotoStorage;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** Takes one photo out and closes the gap it leaves. */
final readonly class RemoveScopeSheetPhotoAction
{
    public function __construct(
        private ScopeSheetWorkspace $workspace,
        private ScopeSheetPhotoStorage $storage,
    ) {}

    public function execute(User $actor, string $claimUuid, PhotoAlbum $album, string $photoUuid): ScopeSheet
    {
        $path = '';

        $sheet = $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $locked) use ($album, $photoUuid, &$path): void {
            $photo = $album->photos($locked)->where('uuid', $photoUuid)->firstOrFail();
            $path = $photo->photo_path;
            $photo->delete();
            Ordering::number($album->photos($locked)->get()->all(), 'photo_order');
        });

        // Only after the commit that removed its row.
        $this->storage->forget([$path]);

        return $sheet;
    }
}
