<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Persistence\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Domain\Enums\CampaignAssetStatus;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Enums\CampaignSceneStatus;
use Modules\Campaigns\Domain\Models\CampaignAssetRecord;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignAssetEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignSceneEloquentModel;
use RuntimeException;

final readonly class EloquentCampaignSceneRepository implements CampaignSceneRepositoryPort
{
    public function replaceForCampaign(string $campaignUuid, array $scenes): void
    {
        $campaign = $this->campaign($campaignUuid);

        DB::transaction(function () use ($campaign, $scenes): void {
            CampaignSceneEloquentModel::query()->where('campaign_id', $campaign->id)->delete();

            foreach ($scenes as $scene) {
                CampaignSceneEloquentModel::query()->create([
                    'campaign_id' => $campaign->id,
                    'scene_number' => $scene->sceneNumber,
                    'start_time' => $scene->startTime,
                    'end_time' => $scene->endTime,
                    'duration' => $scene->duration,
                    'voiceover' => $scene->voiceover,
                    'visual_description' => $scene->visualDescription,
                    'image_prompt' => $scene->imagePrompt,
                    'video_prompt' => $scene->videoPrompt,
                    'on_screen_text' => $scene->onScreenText,
                    'transition' => $scene->transition,
                    'status' => CampaignSceneStatus::Pending->value,
                ]);
            }
        });
    }

    public function forCampaign(string $campaignUuid): Collection
    {
        $campaign = $this->campaign($campaignUuid);

        return CampaignSceneEloquentModel::query()
            ->with('assets')
            ->where('campaign_id', $campaign->id)
            ->orderBy('scene_number')
            ->get()
            ->map(fn (CampaignSceneEloquentModel $scene): CampaignSceneRecord => $this->toRecord($scene, $campaign->uuid));
    }

    public function findByUuid(string $uuid): ?CampaignSceneRecord
    {
        $scene = CampaignSceneEloquentModel::query()
            ->with(['assets', 'campaign:id,uuid'])
            ->where('uuid', $uuid)
            ->first();

        if ($scene === null) {
            return null;
        }

        return $this->toRecord($scene, (string) $scene->campaign?->uuid);
    }

    public function create(string $campaignUuid, array $attributes): CampaignSceneRecord
    {
        $campaign = $this->campaign($campaignUuid);

        $scene = new CampaignSceneEloquentModel;

        foreach ($attributes as $key => $value) {
            $scene->setAttribute($key, $value);
        }

        $scene->setAttribute('campaign_id', $campaign->id);
        $scene->setAttribute(
            'scene_number',
            $attributes['scene_number']
                ?? ((int) CampaignSceneEloquentModel::query()->where('campaign_id', $campaign->id)->max('scene_number') + 1),
        );
        $scene->setAttribute('status', CampaignSceneStatus::Pending->value);
        $scene->save();

        return $this->toRecord($scene->load('assets'), $campaign->uuid);
    }

    public function update(string $uuid, array $attributes): CampaignSceneRecord
    {
        $scene = CampaignSceneEloquentModel::query()->where('uuid', $uuid)->firstOrFail();
        $scene->update($attributes);

        $scene->load(['assets', 'campaign:id,uuid']);

        return $this->toRecord($scene, (string) $scene->campaign?->uuid);
    }

    public function delete(string $uuid): bool
    {
        return (bool) CampaignSceneEloquentModel::query()->where('uuid', $uuid)->delete();
    }

    public function reorder(string $campaignUuid, array $uuids): void
    {
        $campaign = $this->campaign($campaignUuid);

        DB::transaction(function () use ($campaign, $uuids): void {
            $owned = CampaignSceneEloquentModel::query()
                ->where('campaign_id', $campaign->id)
                ->whereIn('uuid', $uuids)
                ->pluck('uuid')
                ->all();

            if (count($owned) !== count($uuids)) {
                throw new RuntimeException('A scene in the reorder payload does not belong to this campaign.');
            }

            // Unsigned column: move every row to a high temporary band first so
            // swapping two adjacent numbers cannot collide with the unique key.
            CampaignSceneEloquentModel::query()
                ->where('campaign_id', $campaign->id)
                ->increment('scene_number', 10000);

            foreach ($uuids as $index => $uuid) {
                CampaignSceneEloquentModel::query()
                    ->where('campaign_id', $campaign->id)
                    ->where('uuid', $uuid)
                    ->update(['scene_number' => $index + 1]);
            }
        });
    }

    public function updateStatus(string $uuid, string $status): void
    {
        CampaignSceneEloquentModel::query()->where('uuid', $uuid)->update(['status' => $status]);
    }

    public function resequence(string $campaignUuid): void
    {
        $campaign = $this->campaign($campaignUuid);

        DB::transaction(function () use ($campaign): void {
            $cursor = 0;
            $scenes = CampaignSceneEloquentModel::query()
                ->where('campaign_id', $campaign->id)
                ->orderBy('scene_number')
                ->lockForUpdate()
                ->get();

            foreach ($scenes as $index => $scene) {
                $duration = max(1, (int) $scene->duration);
                $scene->update([
                    'scene_number' => $index + 1,
                    'start_time' => $cursor,
                    'end_time' => $cursor + $duration,
                    'duration' => $duration,
                ]);
                $cursor += $duration;
            }
        });
    }

    public function countForCampaign(string $campaignUuid): int
    {
        $campaign = $this->campaign($campaignUuid);

        return CampaignSceneEloquentModel::query()->where('campaign_id', $campaign->id)->count();
    }

    public function allHaveVideo(string $campaignUuid): bool
    {
        $campaign = $this->campaign($campaignUuid);

        $total = CampaignSceneEloquentModel::query()->where('campaign_id', $campaign->id)->count();

        if ($total === 0) {
            return false;
        }

        $withVideo = CampaignSceneEloquentModel::query()
            ->where('campaign_id', $campaign->id)
            ->whereHas('assets', static fn ($query) => $query->where('type', CampaignAssetType::Video->value))
            ->count();

        return $total === $withVideo;
    }

    public function allHaveStoryboardAssets(string $campaignUuid): bool
    {
        $campaign = $this->campaign($campaignUuid);

        $total = CampaignSceneEloquentModel::query()->where('campaign_id', $campaign->id)->count();

        if ($total === 0) {
            return false;
        }

        $ready = CampaignSceneEloquentModel::query()
            ->where('campaign_id', $campaign->id)
            ->whereHas('assets', static fn ($query) => $query->where('type', CampaignAssetType::Image->value))
            ->whereHas('assets', static fn ($query) => $query->where('type', CampaignAssetType::Voiceover->value))
            ->count();

        return $total === $ready;
    }

    private function campaign(string $uuid): CampaignEloquentModel
    {
        return CampaignEloquentModel::query()->where('uuid', $uuid)->firstOrFail();
    }

    private function toRecord(CampaignSceneEloquentModel $scene, string $campaignUuid): CampaignSceneRecord
    {
        $assets = $scene->relationLoaded('assets') ? $scene->assets : $scene->assets()->get();

        $latest = static function (CampaignAssetType $type) use ($assets, $campaignUuid, $scene): ?CampaignAssetRecord {
            $asset = $assets
                ->where('type', $type->value)
                ->sortByDesc('id')
                ->first();

            return $asset instanceof CampaignAssetEloquentModel
                ? self::assetRecord($asset, $campaignUuid, (string) $scene->uuid)
                : null;
        };

        return new CampaignSceneRecord(
            uuid: (string) $scene->uuid,
            campaignUuid: $campaignUuid,
            sceneNumber: (int) $scene->scene_number,
            startTime: (int) $scene->start_time,
            endTime: (int) $scene->end_time,
            duration: (int) $scene->duration,
            voiceover: (string) $scene->voiceover,
            visualDescription: (string) $scene->visual_description,
            imagePrompt: (string) $scene->image_prompt,
            videoPrompt: (string) $scene->video_prompt,
            onScreenText: $scene->on_screen_text,
            transition: $scene->transition,
            status: CampaignSceneStatus::from((string) $scene->status),
            image: $latest(CampaignAssetType::Image),
            voiceoverAsset: $latest(CampaignAssetType::Voiceover),
            video: $latest(CampaignAssetType::Video),
            createdAt: $scene->created_at?->toImmutable(),
        );
    }

    public static function assetRecord(CampaignAssetEloquentModel $asset, string $campaignUuid, ?string $sceneUuid): CampaignAssetRecord
    {
        return new CampaignAssetRecord(
            uuid: (string) $asset->uuid,
            campaignUuid: $campaignUuid,
            sceneUuid: $sceneUuid,
            type: CampaignAssetType::from((string) $asset->type),
            status: CampaignAssetStatus::from((string) $asset->status),
            disk: (string) $asset->disk,
            path: (string) $asset->path,
            mime: $asset->mime,
            bytes: (int) $asset->bytes,
            width: $asset->width,
            height: $asset->height,
            durationMs: $asset->duration_ms,
            provider: $asset->provider,
            model: $asset->model,
            prompt: $asset->prompt,
            meta: $asset->meta,
            createdAt: $asset->created_at?->toImmutable(),
        );
    }
}
