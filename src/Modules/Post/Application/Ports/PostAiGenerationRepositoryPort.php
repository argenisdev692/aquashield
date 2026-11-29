<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use Modules\Post\Application\DTOs\GeneratedPostContentData;
use Modules\Post\Application\DTOs\PostAiGenerationData;

interface PostAiGenerationRepositoryPort
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): PostAiGenerationData;

    public function findByUuid(string $uuid): ?PostAiGenerationData;

    public function findByUuidForUser(string $uuid, int $userId): ?PostAiGenerationData;

    /** @param array<string, mixed> $attributes */
    public function update(string $uuid, array $attributes): PostAiGenerationData;

    public function markProgress(
        string $uuid,
        string $status,
        string $message,
        int $progress,
        int $iteration,
    ): void;

    public function markCompleted(string $uuid, GeneratedPostContentData $result): void;

    public function markFailed(string $uuid, string $safeMessage): void;
}
