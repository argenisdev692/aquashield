<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $campaign_id
 * @property int|null $scene_id
 * @property string $type
 * @property string $status
 * @property string $disk
 * @property string $path
 * @property string|null $mime
 * @property int $bytes
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration_ms
 * @property string|null $provider
 * @property string|null $model
 * @property string|null $prompt
 * @property array<string, mixed>|null $meta
 */
#[Table('campaign_assets')]
#[Fillable([
    'uuid', 'campaign_id', 'scene_id', 'type', 'status', 'disk', 'path', 'mime', 'bytes',
    'width', 'height', 'duration_ms', 'provider', 'model', 'prompt', 'meta',
])]
final class CampaignAssetEloquentModel extends Model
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
     * @return BelongsTo<CampaignSceneEloquentModel, $this>
     */
    public function scene(): BelongsTo
    {
        return $this->belongsTo(CampaignSceneEloquentModel::class, 'scene_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campaign_id' => 'integer',
            'scene_id' => 'integer',
            'bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_ms' => 'integer',
            'meta' => 'array',
        ];
    }
}
