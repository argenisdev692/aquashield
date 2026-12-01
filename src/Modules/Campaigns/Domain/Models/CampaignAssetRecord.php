<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

use Carbon\CarbonImmutable;
use JsonSerializable;
use Modules\Campaigns\Domain\Enums\CampaignAssetStatus;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;

/**
 * One stored media object. `path` is the private storage key; a signed URL is
 * minted per read and never persisted.
 */
final readonly class CampaignAssetRecord implements JsonSerializable
{
    public function __construct(
        public string $uuid,
        public string $campaignUuid,
        public ?string $sceneUuid,
        public CampaignAssetType $type,
        public CampaignAssetStatus $status,
        public string $disk,
        public string $path,
        public ?string $mime = null,
        public int $bytes = 0,
        public ?int $width = null,
        public ?int $height = null,
        public ?int $durationMs = null,
        public ?string $provider = null,
        public ?string $model = null,
        public ?string $prompt = null,
        public ?array $meta = null,
        public ?CarbonImmutable $createdAt = null,
    ) {}

    /**
     * The browser needs identity and playback metadata, never the private
     * object key, disk, provider prompt or meta. This is the allowlist the
     * Studio payload is built from (OWASP API3).
     *
     * @return array{uuid: string, type: string, status: string, mime: ?string, bytes: int, width: ?int, height: ?int, durationMs: ?int, createdAt: ?CarbonImmutable}
     */
    public function jsonSerialize(): array
    {
        return [
            'uuid' => $this->uuid,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'mime' => $this->mime,
            'bytes' => $this->bytes,
            'width' => $this->width,
            'height' => $this->height,
            'durationMs' => $this->durationMs,
            'createdAt' => $this->createdAt,
        ];
    }
}
