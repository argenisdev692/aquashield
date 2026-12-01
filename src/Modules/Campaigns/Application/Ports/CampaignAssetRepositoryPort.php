<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

use Illuminate\Support\Collection;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Models\CampaignAssetRecord;

interface CampaignAssetRepositoryPort
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function create(string $campaignUuid, array $attributes): CampaignAssetRecord;

    /**
     * @param array<string, mixed> $attributes
     */
    public function createForScene(string $campaignUuid, string $sceneUuid, array $attributes): CampaignAssetRecord;

    public function findByUuid(string $uuid): ?CampaignAssetRecord;

    /**
     * @return Collection<int, CampaignAssetRecord>
     */
    public function forCampaign(string $campaignUuid): Collection;

    public function latestForScene(string $sceneUuid, CampaignAssetType $type): ?CampaignAssetRecord;

    public function delete(string $uuid): bool;

    /**
     * Remove every asset of one type for a scene. A regeneration can leave an
     * older row behind; deleting only the latest would make the previous,
     * stale asset resurface in the Studio.
     */
    public function deleteForSceneType(string $sceneUuid, CampaignAssetType $type): void;
}
