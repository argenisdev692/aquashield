<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Modules\ScopeSheets\Enums\PresentationPhotoType;

/**
 * @property int $scope_sheet_id
 * @property PresentationPhotoType $photo_type
 *
 * @mixin \Eloquent
 */
#[Table('scope_sheet_presentations')]
final class ScopeSheetPresentation extends ScopeSheetPhoto
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [...parent::casts(), 'photo_type' => PresentationPhotoType::class];
    }
}
