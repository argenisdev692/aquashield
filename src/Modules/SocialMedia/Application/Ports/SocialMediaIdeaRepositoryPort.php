<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Ports;

use Illuminate\Support\Collection;
use Modules\SocialMedia\Application\DTOs\SocialMediaIdeaData;
use Modules\SocialMedia\Application\DTOs\SocialMediaTopicIdeaData;

interface SocialMediaIdeaRepositoryPort
{
    /**
     * @return Collection<int, SocialMediaIdeaData>
     */
    public function latestForUser(?int $userId, int $limit = 50): Collection;

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): SocialMediaIdeaData;

    /**
     * Null when the idea does not exist or is owned by another user.
     *
     * @param array<string, mixed> $attributes
     */
    public function update(string $uuid, ?int $userId, array $attributes): ?SocialMediaIdeaData;

    public function delete(string $uuid, ?int $userId): bool;

    /**
     * Persist an AI suggestion batch, skipping titles the user already saved.
     *
     * @param list<SocialMediaTopicIdeaData> $ideas
     */
    public function saveSuggestions(
        array $ideas,
        ?int $userId,
        ?string $niche,
        ?string $audience,
        ?string $businessGoal,
    ): int;
}
