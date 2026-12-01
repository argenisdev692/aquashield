<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('campaign_exports')]
#[Fillable(['uuid', 'campaign_id', 'path', 'format', 'status', 'expires_at'])]
final class CampaignExportEloquentModel extends Model
{
    use HasUuids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return BelongsTo<CampaignEloquentModel, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(CampaignEloquentModel::class, 'campaign_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campaign_id' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
