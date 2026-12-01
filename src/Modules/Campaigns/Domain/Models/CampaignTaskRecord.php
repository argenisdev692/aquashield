<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

use Carbon\CarbonImmutable;
use JsonSerializable;

final readonly class CampaignTaskRecord implements JsonSerializable
{
    public function __construct(
        public string $uuid,
        public string $campaignUuid,
        public ?string $sceneUuid,
        public string $type,
        public string $provider,
        public ?string $providerTaskId,
        public string $status,
        public int $progress,
        public int $attempts,
        public string $idempotencyKey,
        public ?array $request = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public int $costMinor = 0,
        public ?CarbonImmutable $createdAt = null,
    ) {}

    /**
     * Provider task ids, idempotency keys, request payloads and raw provider
     * errors stay server-side. The Studio progress panel needs only the
     * lifecycle/progress fields.
     *
     * @return array{uuid: string, sceneUuid: ?string, type: string, status: string, progress: int, attempts: int, costMinor: int, createdAt: ?CarbonImmutable}
     */
    public function jsonSerialize(): array
    {
        return [
            'uuid' => $this->uuid,
            'sceneUuid' => $this->sceneUuid,
            'type' => $this->type,
            'status' => $this->status,
            'progress' => $this->progress,
            'attempts' => $this->attempts,
            'costMinor' => $this->costMinor,
            'createdAt' => $this->createdAt,
        ];
    }
}
