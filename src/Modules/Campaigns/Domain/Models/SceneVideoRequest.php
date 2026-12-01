<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

/**
 * A scene video submission. `imageUrl` is a short-lived signed URL to the
 * private storyboard image; the provider fetches it, we never expose the key.
 */
final readonly class SceneVideoRequest
{
    public function __construct(
        public string $campaignUuid,
        public string $sceneUuid,
        public string $prompt,
        public string $imageUrl,
        public string $idempotencyKey,
        public string $aspectRatio,
        public string $resolution,
        public int $durationSeconds,
    ) {}
}
