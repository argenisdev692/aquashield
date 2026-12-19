<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Support\Ordering;
use Modules\ScopeSheets\Support\PhotoAlbum;
use Modules\ScopeSheets\Support\ScopeSheetWorkspace;

/** Puts an album in the order the PDF should print it. */
final readonly class ReorderScopeSheetPhotosAction
{
    public function __construct(private ScopeSheetWorkspace $workspace) {}

    /**
     * @param list<string> $uuids
     *
     * @throws ValidationException
     */
    public function execute(User $actor, string $claimUuid, PhotoAlbum $album, array $uuids): ScopeSheet
    {
        return $this->workspace->change($actor, $claimUuid, static function (ScopeSheet $locked) use ($album, $uuids): void {
            Ordering::arrange($album->photos($locked)->get(), $uuids, 'photo_order');
        });
    }
}
