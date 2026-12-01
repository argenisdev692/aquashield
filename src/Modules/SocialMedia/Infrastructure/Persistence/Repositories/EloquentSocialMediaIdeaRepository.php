<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Persistence\Repositories;

use Illuminate\Support\Collection;
use Modules\SocialMedia\Application\DTOs\SocialMediaIdeaData;
use Modules\SocialMedia\Application\Ports\SocialMediaIdeaRepositoryPort;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaIdeaEloquentModel;

final class EloquentSocialMediaIdeaRepository implements SocialMediaIdeaRepositoryPort
{
    public function latestForUser(?int $userId, int $limit = 50): Collection
    {
        return SocialMediaIdeaEloquentModel::query()
            ->when($userId !== null, fn ($query) => $query->where('created_by', $userId))
            ->orderByDesc('created_at')
            ->limit(max(1, min($limit, 100)))
            ->get()
            ->map(fn (SocialMediaIdeaEloquentModel $idea): SocialMediaIdeaData => $this->toData($idea));
    }

    public function create(array $attributes): SocialMediaIdeaData
    {
        return $this->toData(
            SocialMediaIdeaEloquentModel::query()->create($attributes),
        );
    }

    public function update(string $uuid, ?int $userId, array $attributes): ?SocialMediaIdeaData
    {
        $idea = SocialMediaIdeaEloquentModel::query()
            ->where('uuid', $uuid)
            ->when($userId !== null, fn ($query) => $query->where('created_by', $userId))
            ->first();

        if ($idea === null) {
            return null;
        }

        $idea->update($attributes);

        return $this->toData($idea->refresh());
    }

    public function delete(string $uuid, ?int $userId): bool
    {
        return SocialMediaIdeaEloquentModel::query()
            ->where('uuid', $uuid)
            ->when($userId !== null, fn ($query) => $query->where('created_by', $userId))
            ->delete() > 0;
    }

    public function saveSuggestions(
        array $ideas,
        ?int $userId,
        ?string $niche,
        ?string $audience,
        ?string $businessGoal,
    ): int {
        if ($userId === null) {
            return 0;
        }

        $created = 0;

        foreach ($ideas as $idea) {
            $record = SocialMediaIdeaEloquentModel::query()->firstOrCreate(
                [
                    'created_by' => $userId,
                    'source' => 'ai',
                    'title' => $idea->title,
                ],
                [
                    'niche' => $niche,
                    'angle' => $idea->angle,
                    'hook' => $idea->hook,
                    'key_trend' => $idea->keyTrend,
                    'audience' => $audience,
                    'platform' => $idea->platform,
                    'funnel_stage' => $idea->funnelStage,
                    'business_goal' => $businessGoal,
                ],
            );

            if ($record->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    private function toData(SocialMediaIdeaEloquentModel $idea): SocialMediaIdeaData
    {
        return new SocialMediaIdeaData(
            uuid: $idea->uuid,
            niche: $idea->niche,
            title: $idea->title,
            angle: $idea->angle,
            hook: $idea->hook,
            keyTrend: $idea->key_trend,
            audience: $idea->audience,
            platform: $idea->platform,
            funnelStage: $idea->funnel_stage,
            businessGoal: $idea->business_goal,
            source: $idea->source,
            createdAt: $idea->created_at?->toIso8601String() ?? '',
            updatedAt: $idea->updated_at?->toIso8601String() ?? '',
        );
    }
}
