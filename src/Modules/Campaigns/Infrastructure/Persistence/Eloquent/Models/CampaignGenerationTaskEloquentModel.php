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
 * @property string $provider
 * @property string|null $provider_task_id
 * @property string $status
 * @property int $progress
 * @property int $attempts
 * @property string $idempotency_key
 * @property array<string, mixed>|null $request
 * @property string|null $error_code
 * @property string|null $error_message
 * @property int $cost_minor
 */
#[Table('campaign_generation_tasks')]
#[Fillable([
    'uuid', 'campaign_id', 'scene_id', 'type', 'provider', 'provider_task_id', 'status',
    'progress', 'attempts', 'idempotency_key', 'request', 'error_code', 'error_message',
    'cost_minor', 'started_at', 'finished_at',
])]
final class CampaignGenerationTaskEloquentModel extends Model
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
            'progress' => 'integer',
            'attempts' => 'integer',
            'request' => 'array',
            'cost_minor' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
