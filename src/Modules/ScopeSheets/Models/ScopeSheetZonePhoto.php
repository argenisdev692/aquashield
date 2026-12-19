<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Models;

use Illuminate\Database\Eloquent\Attributes\Table;

/**
 * @property int $scope_sheet_zone_id
 *
 * @mixin \Eloquent
 */
#[Table('scope_sheet_zone_photos')]
final class ScopeSheetZonePhoto extends ScopeSheetPhoto {}
