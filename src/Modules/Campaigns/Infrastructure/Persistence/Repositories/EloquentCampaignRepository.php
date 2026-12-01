<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Persistence\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Data\CampaignFilterData;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignConflictException;
use Modules\Campaigns\Domain\Exceptions\CampaignNotFoundException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;

/**
 * Eloquent adapter for {@see CampaignRepositoryPort}.
 *
 * Two responsibilities, both Infrastructure-only: map a row onto the
 * {@see CampaignRecord} read model, and own the transaction for every write.
 * The Application layer addresses rows by UUID, so it never holds a stale
 * model across a request or a retried job.
 *
 * Bulk soft-delete/restore are implemented here rather than in a shared trait:
 * this is the only consumer, and a `Shared\...\Concerns` trait with one user is
 * speculative structure (`SKILL-ARCHITECTURE` §5). The two bodies match
 * `EloquentSocialMediaContentRepository` line for line, which is the accepted
 * duplication of a shape, not of a rule.
 */
final class EloquentCampaignRepository implements CampaignRepositoryPort
{
    public function paginate(CampaignFilterData $filters, int $perPage, ?int $ownerId = null): LengthAwarePaginator
    {
        return CampaignEloquentModel::query()
            ->when($filters->status === 'suspended', fn ($q) => $q->onlyTrashed())
            ->when($ownerId !== null, fn ($q) => $q->where('created_by', $ownerId))
            ->applyFilters($filters)
            ->with('creator:id,first_name,last_name')
            ->select([
                'id', 'uuid', 'topic', 'headline', 'status', 'business_goal', 'funnel_stage', 'platform',
                'ad_format', 'language', 'provider', 'overall_score_avg', 'success_probability_label',
                'all_scores_pass', 'quality_warning', 'scheduled_at', 'published_at', 'created_by',
                // The appended `cover_image_url` accessor reads this column; without
                // it strict mode throws MissingAttributeException on every list row.
                'cover_image_path',
                'created_at', 'deleted_at',
            ])
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (CampaignEloquentModel $campaign): CampaignRecord => $this->toRecord($campaign));
    }

    public function findByUuid(string $uuid): ?CampaignRecord
    {
        $campaign = CampaignEloquentModel::withTrashed()
            ->with('creator:id,first_name,last_name')
            ->where('uuid', $uuid)
            ->first();

        return $campaign === null ? null : $this->toRecord($campaign);
    }

    public function dueForScheduledPublishing(): LazyCollection
    {
        return CampaignEloquentModel::query()
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->whereColumn('approved_script_version', 'script_version')
            ->orderBy('id')
            ->lazyById(500)
            ->map(fn (CampaignEloquentModel $campaign): CampaignRecord => $this->toRecord($campaign));
    }

    public function findInFlight(int $createdBy, string $briefHash, int $withinMinutes = 15): ?CampaignRecord
    {
        $campaign = CampaignEloquentModel::query()
            ->where('created_by', $createdBy)
            ->where('brief_hash', $briefHash)
            ->where('status', CampaignStatus::ScriptGenerating->value)
            ->where('created_at', '>=', now()->subMinutes(max(1, $withinMinutes)))
            ->latest('id')
            ->first();

        return $campaign === null ? null : $this->toRecord($campaign);
    }

    public function create(array $attributes): CampaignRecord
    {
        return DB::transaction(function () use ($attributes): CampaignRecord {
            return $this->toRecord(CampaignEloquentModel::query()->create($attributes));
        });
    }

    public function update(string $uuid, array $attributes, ?int $expectedScriptVersion = null): CampaignRecord
    {
        return DB::transaction(function () use ($uuid, $attributes, $expectedScriptVersion): CampaignRecord {
            $campaign = CampaignEloquentModel::withTrashed()
                ->where('uuid', $uuid)
                ->lockForUpdate()
                ->first();

            if ($campaign === null) {
                throw CampaignNotFoundException::forUuid($uuid);
            }

            if ($expectedScriptVersion !== null && (int) $campaign->script_version !== $expectedScriptVersion) {
                throw CampaignConflictException::forUuid($uuid);
            }

            $campaign->update($attributes);

            return $this->toRecord($campaign->refresh());
        });
    }

    public function softDelete(string $uuid): bool
    {
        return (bool) CampaignEloquentModel::query()->where('uuid', $uuid)->delete();
    }

    public function restore(string $uuid): bool
    {
        return (bool) CampaignEloquentModel::onlyTrashed()->where('uuid', $uuid)->restore();
    }

    /**
     * @param array<int, string> $uuids
     */
    public function bulkSoftDeleteByUuid(array $uuids, ?int $ownerId = null): int
    {
        return CampaignEloquentModel::query()
            ->when($ownerId !== null, fn ($q) => $q->where('created_by', $ownerId))
            ->whereIn('uuid', $uuids)
            ->delete();
    }

    /**
     * @param array<int, string> $uuids
     */
    public function bulkRestoreByUuid(array $uuids, ?int $ownerId = null): int
    {
        return CampaignEloquentModel::onlyTrashed()
            ->when($ownerId !== null, fn ($q) => $q->where('created_by', $ownerId))
            ->whereIn('uuid', $uuids)
            ->restore();
    }

    /**
     * Maps a row onto the read model. A list query selects a projection, so
     * every optional field is read only when the column is actually present —
     * touching a missing attribute is a `MissingAttributeException` under
     * `Model::shouldBeStrict()`.
     */
    private function toRecord(CampaignEloquentModel $campaign): CampaignRecord
    {
        $attributes = $campaign->getAttributes();

        $value = fn (string $key): mixed => array_key_exists($key, $attributes)
            ? $campaign->getAttribute($key)
            : null;

        $creator = $campaign->relationLoaded('creator') ? $campaign->getRelation('creator') : null;

        return new CampaignRecord(
            uuid: (string) $campaign->uuid,
            status: $campaign->status,
            topic: (string) $campaign->topic,
            niche: $value('niche'),
            angle: $value('angle'),
            hook: $value('hook'),
            keyTrend: $value('key_trend'),
            audience: $value('audience'),
            businessGoal: $value('business_goal'),
            brandVoice: $value('brand_voice'),
            funnelStage: $value('funnel_stage'),
            platform: $value('platform'),
            adFormat: $value('ad_format'),
            language: $value('language'),
            provider: $value('provider'),
            scheduledAt: $this->toImmutable($value('scheduled_at')),
            publishedAt: $this->toImmutable($value('published_at')),
            brief: $value('brief'),
            service: $value('service'),
            offer: $value('offer'),
            additionalInstructions: $value('additional_instructions'),
            aspectRatio: (string) ($value('aspect_ratio') ?? '9:16'),
            targetDuration: (int) ($value('target_duration') ?? 30),
            voiceId: $value('voice_id'),
            scriptVersion: (int) ($value('script_version') ?? 1),
            approvedScriptVersion: $value('approved_script_version'),
            approvedStoryboardVersion: $value('approved_storyboard_version'),
            approvedSnapshotHash: $value('approved_snapshot_hash'),
            approvedAt: $this->toImmutable($value('approved_at')),
            approvedBy: $value('approved_by'),
            videoApprovedAt: $this->toImmutable($value('video_approved_at')),
            videoApprovedBy: $value('video_approved_by'),
            videoApprovalHash: $value('video_approval_hash'),
            estimatedCostMinor: (int) ($value('estimated_cost_minor') ?? 0),
            spentCostMinor: (int) ($value('spent_cost_minor') ?? 0),
            headline: $value('headline'),
            primaryText: $value('primary_text'),
            description: $value('description'),
            callToAction: $value('call_to_action'),
            hashtags: $value('hashtags'),
            leadFormQuestions: $value('lead_form_questions'),
            targetingSuggestions: $value('targeting_suggestions'),
            platforms: $value('platforms'),
            coverImagePath: $value('cover_image_path'),
            coverImageUrl: $value('cover_image_path') !== null ? $campaign->cover_image_url : null,
            coverImagePrompt: $value('cover_image_prompt'),
            scores: $value('scores'),
            audienceFitScore: $value('audience_fit_score'),
            viralityScore: $value('virality_score'),
            roiPotentialScore: $value('roi_potential_score'),
            leadQualityScore: $value('lead_quality_score'),
            trendRelevanceScore: $value('trend_relevance_score'),
            overallScoreAvg: $value('overall_score_avg'),
            successProbabilityLabel: $value('success_probability_label'),
            allScoresPass: (bool) ($value('all_scores_pass') ?? false),
            iterationsRequired: $value('iterations_required'),
            qualityWarning: (bool) ($value('quality_warning') ?? false),
            qualityWarningMessage: $value('quality_warning_message'),
            optimizationSuggestions: $value('optimization_suggestions'),
            researchSources: $value('research_sources'),
            tavilyDataUsed: $value('tavily_data_used'),
            aiDetectionRisk: $value('ai_detection_risk'),
            createdBy: $value('created_by'),
            creatorName: $creator === null
                ? null
                : trim(($creator->first_name ?? '').' '.($creator->last_name ?? '')),
            createdAt: $this->toImmutable($value('created_at')),
            updatedAt: $this->toImmutable($value('updated_at')),
            deletedAt: $this->toImmutable($value('deleted_at')),
        );
    }

    private function toImmutable(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        return null;
    }
}
