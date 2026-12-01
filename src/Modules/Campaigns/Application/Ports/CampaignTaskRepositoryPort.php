<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

use Illuminate\Support\Collection;
use Modules\Campaigns\Domain\Models\CampaignTaskRecord;

interface CampaignTaskRepositoryPort
{
    /**
     * @param array<string, mixed> $request
     */
    public function createOrGet(
        string $campaignUuid,
        ?string $sceneUuid,
        string $type,
        string $provider,
        string $idempotencyKey,
        array $request = [],
    ): CampaignTaskRecord;

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(string $uuid, array $attributes): CampaignTaskRecord;

    public function findByUuid(string $uuid): ?CampaignTaskRecord;

    public function findByProviderTaskId(string $provider, string $taskId): ?CampaignTaskRecord;

    /**
     * @return Collection<int, CampaignTaskRecord>
     */
    public function forCampaign(string $campaignUuid): Collection;

    public function deleteForSceneType(string $sceneUuid, string $type): void;
}
