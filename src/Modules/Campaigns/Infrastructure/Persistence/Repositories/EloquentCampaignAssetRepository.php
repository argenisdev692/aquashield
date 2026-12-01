<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Persistence\Repositories;

use Illuminate\Support\Collection;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Models\CampaignAssetRecord;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignAssetEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignSceneEloquentModel;

final readonly class EloquentCampaignAssetRepository implements CampaignAssetRepositoryPort
{
    public function create(string $campaignUuid, array $attributes): CampaignAssetRecord
    {
        $campaign = CampaignEloquentModel::query()->where('uuid', $campaignUuid)->firstOrFail();

        $asset = new CampaignAssetEloquentModel;
        $asset->setAttribute('campaign_id', $campaign->id);

        foreach ($attributes as $key => $value) {
            $asset->setAttribute($key, $value);
        }

        $asset->save();

        return $this->findByUuid((string) $asset->uuid)
            ?? throw new \RuntimeException('The asset was created but could not be re-read.');
    }

    public function createForScene(string $campaignUuid, string $sceneUuid, array $attributes): CampaignAssetRecord
    {
        $scene = CampaignSceneEloquentModel::query()->where('uuid', $sceneUuid)->firstOrFail();

        return $this->create($campaignUuid, [
            ...$attributes,
            'scene_id' => $scene->id,
        ]);
    }

    public function findByUuid(string $uuid): ?CampaignAssetRecord
    {
        $asset = CampaignAssetEloquentModel::query()
            ->with(['campaign:id,uuid', 'scene:id,uuid'])
            ->where('uuid', $uuid)
            ->first();

        if ($asset === null) {
            return null;
        }

        return EloquentCampaignSceneRepository::assetRecord(
            $asset,
            (string) $asset->campaign?->uuid,
            $asset->scene?->uuid,
        );
    }

    public function forCampaign(string $campaignUuid): Collection
    {
        $campaign = CampaignEloquentModel::query()->where('uuid', $campaignUuid)->firstOrFail();

        return CampaignAssetEloquentModel::query()
            ->with(['campaign:id,uuid', 'scene:id,uuid'])
            ->where('campaign_id', $campaign->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (CampaignAssetEloquentModel $asset): CampaignAssetRecord => EloquentCampaignSceneRepository::assetRecord(
                $asset,
                (string) $asset->campaign?->uuid,
                $asset->scene?->uuid,
            ));
    }

    public function latestForScene(string $sceneUuid, CampaignAssetType $type): ?CampaignAssetRecord
    {
        $scene = CampaignSceneEloquentModel::query()->where('uuid', $sceneUuid)->first();

        if ($scene === null) {
            return null;
        }

        $asset = CampaignAssetEloquentModel::query()
            ->with(['campaign:id,uuid', 'scene:id,uuid'])
            ->where('scene_id', $scene->id)
            ->where('type', $type->value)
            ->orderByDesc('id')
            ->first();

        if ($asset === null) {
            return null;
        }

        return EloquentCampaignSceneRepository::assetRecord(
            $asset,
            (string) $asset->campaign?->uuid,
            $asset->scene?->uuid,
        );
    }

    public function delete(string $uuid): bool
    {
        return (bool) CampaignAssetEloquentModel::query()->where('uuid', $uuid)->delete();
    }

    public function deleteForSceneType(string $sceneUuid, CampaignAssetType $type): void
    {
        $scene = CampaignSceneEloquentModel::query()->where('uuid', $sceneUuid)->first();

        if ($scene === null) {
            return;
        }

        CampaignAssetEloquentModel::query()
            ->where('scene_id', $scene->id)
            ->where('type', $type->value)
            ->delete();
    }
}
