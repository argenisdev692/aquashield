<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What a photo of the property and a photo of an area share: a private object
 * and its place in an ordered album. Written by the server only.
 *
 * @property int $id
 * @property string $uuid
 * @property string $photo_path
 * @property int $photo_order 1-based and gapless within its album
 *
 * @mixin \Eloquent
 */
abstract class ScopeSheetPhoto extends Model
{
    use HasUuids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['photo_order' => 'integer'];
    }
}
