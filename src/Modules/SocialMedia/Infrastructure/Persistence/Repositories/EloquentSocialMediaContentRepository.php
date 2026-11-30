<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Persistence\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentFilterData;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentListItemData;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Application\ReadModels\SocialMediaContentPublicReadModel;
use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;
use Modules\SocialMedia\Domain\Enums\SocialMediaContentStatus;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaContentNotFoundException;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaContentEloquentModel;

/**
 * Eloquent adapter for {@see SocialMediaContentRepositoryPort}. Bulk
 * soft-delete/restore are implemented inline (the same shape as
 * EloquentPostRepository); a one-consumer Shared trait would be boilerplate.
 */
final class EloquentSocialMediaContentRepository implements SocialMediaContentRepositoryPort
{
    public function paginate(SocialMediaContentFilterData $filters, int $perPage): LengthAwarePaginator
    {
        $paginator = SocialMediaContentEloquentModel::query()
            ->when($filters->status === 'suspended', fn ($q) => $q->onlyTrashed())
            ->applyFilters($filters)
            ->with('user:id,first_name,last_name')
            // `cover_image_path` is not shown as a column — it is the source of
            // the appended `cover_image_url` accessor. Omitting it made every
            // list row report `cover_image_url: null` regardless of the stored
            // asset, and would raise MissingAttributeException the moment
            // `Model::preventAccessingMissingAttributes()` is switched on.
            ->select([
                'id', 'uuid', 'topic', 'status', 'business_goal', 'funnel_stage', 'language',
                'provider', 'overall_score_avg', 'all_scores_pass', 'quality_warning',
                'cover_image_path', 'scheduled_at', 'published_at', 'created_by',
                'created_at', 'deleted_at',
            ])
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        return $paginator->through(
            static fn (SocialMediaContentEloquentModel $content): SocialMediaContentListItemData => new SocialMediaContentListItemData(
                uuid: $content->uuid,
                topic: $content->topic,
                status: $content->status->value,
                businessGoal: $content->business_goal->value,
                funnelStage: $content->funnel_stage->value,
                language: $content->language->value,
                provider: $content->provider,
                overallScoreAvg: $content->overall_score_avg,
                allScoresPass: $content->all_scores_pass,
                qualityWarning: $content->quality_warning,
                coverImageUrl: $content->cover_image_url,
                scheduledAt: $content->scheduled_at?->toIso8601String(),
                publishedAt: $content->published_at?->toIso8601String(),
                createdAt: $content->created_at?->toIso8601String() ?? '',
                authorName: $content->relationLoaded('user') ? $content->user?->first_name : null,
                isSuspended: $content->deleted_at !== null,
            ),
        );
    }

    public function findByUuid(string $uuid): ?SocialMediaContentRecord
    {
        return SocialMediaContentEloquentModel::withTrashed()
            ->with('user:id,first_name,last_name')
            ->where('uuid', $uuid)
            ->first();
    }

    public function paginatePublic(int $perPage): LengthAwarePaginator
    {
        $paginator = SocialMediaContentEloquentModel::query()
            ->where('status', SocialMediaContentStatus::Published->value)
            ->select([
                'id', 'uuid', 'topic', 'headline', 'call_to_action', 'hashtags',
                'cover_image_path', 'funnel_stage', 'language', 'published_at',
            ])
            ->orderByDesc('published_at')
            ->paginate($perPage)
            ->withQueryString();

        return $paginator->through(
            static fn (SocialMediaContentEloquentModel $content): SocialMediaContentPublicReadModel => SocialMediaContentPublicReadModel::fromRecord($content),
        );
    }

    public function findPublishedByUuid(string $uuid): ?SocialMediaContentPublicReadModel
    {
        $content = SocialMediaContentEloquentModel::query()
            ->where('status', SocialMediaContentStatus::Published->value)
            ->where('uuid', $uuid)
            ->first();

        return $content === null
            ? null
            : SocialMediaContentPublicReadModel::fromRecord($content, includeBody: true);
    }

    public function dueForScheduledPublishingAfter(int $afterId, int $limit = 200): Collection
    {
        return SocialMediaContentEloquentModel::query()
            ->select(['id', 'uuid', 'status', 'scheduled_at'])
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(max(1, min($limit, 500)))
            ->get()
            ->map(static fn (SocialMediaContentEloquentModel $content): SocialMediaContentRecord => $content);
    }

    public function create(array $attributes): SocialMediaContentRecord
    {
        return SocialMediaContentEloquentModel::query()->create($attributes);
    }

    public function update(string $uuid, array $attributes): SocialMediaContentRecord
    {
        $content = SocialMediaContentEloquentModel::withTrashed()
            ->where('uuid', $uuid)
            ->first();

        if ($content === null) {
            throw SocialMediaContentNotFoundException::forUuid($uuid);
        }

        $content->update($attributes);

        return $content->refresh();
    }

    public function softDelete(string $uuid): bool
    {
        return (bool) SocialMediaContentEloquentModel::query()->where('uuid', $uuid)->delete();
    }

    public function restore(string $uuid): bool
    {
        return (bool) SocialMediaContentEloquentModel::onlyTrashed()->where('uuid', $uuid)->restore();
    }

    /**
     * @param array<int, string> $uuids
     */
    public function bulkSoftDeleteByUuid(array $uuids): int
    {
        return SocialMediaContentEloquentModel::query()->whereIn('uuid', $uuids)->delete();
    }

    /**
     * @param array<int, string> $uuids
     */
    public function bulkRestoreByUuid(array $uuids): int
    {
        return SocialMediaContentEloquentModel::onlyTrashed()->whereIn('uuid', $uuids)->restore();
    }
}
