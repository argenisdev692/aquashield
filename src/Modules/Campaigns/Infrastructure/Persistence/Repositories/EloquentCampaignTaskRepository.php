<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Persistence\Repositories;

use Illuminate\Support\Collection;
use Modules\Campaigns\Application\Ports\CampaignTaskRepositoryPort;
use Modules\Campaigns\Domain\Models\CampaignTaskRecord;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignGenerationTaskEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignSceneEloquentModel;

final readonly class EloquentCampaignTaskRepository implements CampaignTaskRepositoryPort
{
    public function createOrGet(
        string $campaignUuid,
        ?string $sceneUuid,
        string $type,
        string $provider,
        string $idempotencyKey,
        array $request = [],
    ): CampaignTaskRecord {
        $existing = CampaignGenerationTaskEloquentModel::query()
            ->with(['campaign:id,uuid', 'scene:id,uuid'])
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $this->toRecord($existing);
        }

        $campaign = CampaignEloquentModel::query()->where('uuid', $campaignUuid)->firstOrFail();
        $scene = $sceneUuid === null
            ? null
            : CampaignSceneEloquentModel::query()->where('uuid', $sceneUuid)->firstOrFail();

        $task = CampaignGenerationTaskEloquentModel::query()->create([
            'campaign_id' => $campaign->id,
            'scene_id' => $scene?->id,
            'type' => $type,
            'provider' => $provider,
            'status' => 'pending',
            'idempotency_key' => $idempotencyKey,
            'request' => $request,
        ]);

        return $this->toRecord($task->load(['campaign:id,uuid', 'scene:id,uuid']));
    }

    public function update(string $uuid, array $attributes): CampaignTaskRecord
    {
        $task = CampaignGenerationTaskEloquentModel::query()->where('uuid', $uuid)->firstOrFail();
        $task->update($attributes);

        return $this->toRecord($task->refresh()->load(['campaign:id,uuid', 'scene:id,uuid']));
    }

    public function findByUuid(string $uuid): ?CampaignTaskRecord
    {
        $task = CampaignGenerationTaskEloquentModel::query()
            ->with(['campaign:id,uuid', 'scene:id,uuid'])
            ->where('uuid', $uuid)
            ->first();

        return $task === null ? null : $this->toRecord($task);
    }

    public function findByProviderTaskId(string $provider, string $taskId): ?CampaignTaskRecord
    {
        $task = CampaignGenerationTaskEloquentModel::query()
            ->with(['campaign:id,uuid', 'scene:id,uuid'])
            ->where('provider', $provider)
            ->where('provider_task_id', $taskId)
            ->first();

        return $task === null ? null : $this->toRecord($task);
    }

    public function forCampaign(string $campaignUuid): Collection
    {
        $campaign = CampaignEloquentModel::query()->where('uuid', $campaignUuid)->firstOrFail();

        return CampaignGenerationTaskEloquentModel::query()
            ->with(['campaign:id,uuid', 'scene:id,uuid'])
            ->where('campaign_id', $campaign->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (CampaignGenerationTaskEloquentModel $task): CampaignTaskRecord => $this->toRecord($task));
    }

    public function deleteForSceneType(string $sceneUuid, string $type): void
    {
        $scene = CampaignSceneEloquentModel::query()->where('uuid', $sceneUuid)->first();

        if ($scene === null) {
            return;
        }

        CampaignGenerationTaskEloquentModel::query()
            ->where('scene_id', $scene->id)
            ->where('type', $type)
            ->delete();
    }

    private function toRecord(CampaignGenerationTaskEloquentModel $task): CampaignTaskRecord
    {
        return new CampaignTaskRecord(
            uuid: (string) $task->uuid,
            campaignUuid: (string) $task->campaign?->uuid,
            sceneUuid: $task->scene?->uuid,
            type: (string) $task->type,
            provider: (string) $task->provider,
            providerTaskId: $task->provider_task_id,
            status: (string) $task->status,
            progress: (int) $task->progress,
            attempts: (int) $task->attempts,
            idempotencyKey: (string) $task->idempotency_key,
            request: $task->request,
            errorCode: $task->error_code,
            errorMessage: $task->error_message,
            costMinor: (int) $task->cost_minor,
            createdAt: $task->created_at?->toImmutable(),
        );
    }
}
