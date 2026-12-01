<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $uuid
 * @property int $campaign_id
 * @property int $scene_number
 * @property int $start_time
 * @property int $end_time
 * @property int $duration
 * @property string $voiceover
 * @property string $visual_description
 * @property string $image_prompt
 * @property string $video_prompt
 * @property string|null $on_screen_text
 * @property string|null $transition
 * @property string $status
 */
#[Table('campaign_scenes')]
#[Fillable([
    'uuid', 'campaign_id', 'scene_number', 'start_time', 'end_time', 'duration', 'voiceover',
    'visual_description', 'image_prompt', 'video_prompt', 'on_screen_text', 'transition', 'status',
])]
final class CampaignSceneEloquentModel extends Model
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
     * @return HasMany<CampaignAssetEloquentModel, $this>
     */
    public function assets(): HasMany
    {
        return $this->hasMany(CampaignAssetEloquentModel::class, 'scene_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'campaign_id' => 'integer',
            'scene_number' => 'integer',
            'start_time' => 'integer',
            'end_time' => 'integer',
            'duration' => 'integer',
        ];
    }
}
