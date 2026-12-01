<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

use Illuminate\Support\Collection;
use Modules\Campaigns\Data\CampaignVideoSceneData;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;

interface CampaignSceneRepositoryPort
{
    /**
     * @param list<CampaignVideoSceneData> $scenes
     */
    public function replaceForCampaign(string $campaignUuid, array $scenes): void;

    /**
     * @return Collection<int, CampaignSceneRecord>
     */
    public function forCampaign(string $campaignUuid): Collection;

    public function findByUuid(string $uuid): ?CampaignSceneRecord;

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(string $campaignUuid, array $attributes): CampaignSceneRecord;

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(string $uuid, array $attributes): CampaignSceneRecord;

    public function delete(string $uuid): bool;

    /**
     * @param list<string> $uuids
     */
    public function reorder(string $campaignUuid, array $uuids): void;

    public function resequence(string $campaignUuid): void;

    public function updateStatus(string $uuid, string $status): void;

    public function countForCampaign(string $campaignUuid): int;

    public function allHaveVideo(string $campaignUuid): bool;

    public function allHaveStoryboardAssets(string $campaignUuid): bool;
}
