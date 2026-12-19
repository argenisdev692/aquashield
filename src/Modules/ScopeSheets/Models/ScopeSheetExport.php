<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The PDF of a registered scope sheet. Written by the queued job only.
 *
 * @property int $scope_sheet_id
 * @property string $full_pdf_path
 * @property int $revision the revision of the sheet it prints
 * @property int $generated_by who registered it
 * @property CarbonImmutable|null $updated_at
 *
 * @mixin \Eloquent
 */
#[Table('scope_sheet_exports')]
final class ScopeSheetExport extends Model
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
        return [
            'scope_sheet_id' => 'integer',
            'revision' => 'integer',
            'generated_by' => 'integer',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
