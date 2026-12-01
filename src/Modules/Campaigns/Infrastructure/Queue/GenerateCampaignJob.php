<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Queue;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Campaigns\Application\Commands\RunCampaignGenerationHandler;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Data\GenerateCampaignData;
use Modules\Campaigns\Data\PlatformCampaignContentData;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Shared\Domain\Ports\AuditPort;
use Throwable;

/**
 * Thin queue shell around {@see RunCampaignGenerationHandler}: it owns the
 * transaction, the persistence mapping and the audit entry, and nothing else.
 *
 * The script is the only thing this job produces. Images, voiceover and video
 * are dispatched by explicit endpoints after the human approval gate, so a
 * retry of this job can never re-bill an asset provider.
 */
#[Queue('ai')]
#[Tries(3)]
#[Backoff([60, 300])]
#[Timeout(900)]
final class GenerateCampaignJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 1200;

    public function __construct(
        private readonly string $campaignUuid,
        private readonly GenerateCampaignData $data,
        private readonly ?int $causerId = null,
    ) {}

    public function uniqueId(): string
    {
        return $this->campaignUuid;
    }

    public function handle(
        RunCampaignGenerationHandler $run,
        CampaignRepositoryPort $repository,
        CampaignSceneRepositoryPort $scenes,
        AuditPort $audit,
    ): void {
        $campaign = $repository->findByUuid($this->campaignUuid);

        if ($campaign === null) {
            Log::warning('campaigns.generation.campaign_missing', ['uuid' => $this->campaignUuid]);

            return;
        }

        // Idempotency guard: a duplicate dispatch or a retry of a run that has
        // already terminalised must not spend another provider budget.
        if ($campaign->status !== CampaignStatus::ScriptGenerating) {
            Log::info('campaigns.generation.not_generating', [
                'uuid' => $this->campaignUuid,
                'status' => $campaign->status->value,
            ]);

            return;
        }

        $causer = $this->causerId !== null ? User::find($this->causerId) : null;

        $result = $run->handle($this->campaignUuid, $this->data, $causer);

        $nextVersion = $campaign->headline === null && $campaign->approvedScriptVersion === null
            ? $campaign->scriptVersion
            : $campaign->scriptVersion + 1;

        DB::transaction(function () use ($repository, $scenes, $result, $campaign, $nextVersion): void {
            $repository->update($campaign->uuid, [
                'headline' => $result->headline,
                'primary_text' => $result->primaryText,
                'description' => $result->description,
                'call_to_action' => $result->callToAction,
                'hashtags' => $result->hashtags,
                'lead_form_questions' => $result->leadFormQuestions,
                'targeting_suggestions' => $result->targetingSuggestions,
                'platforms' => array_map(
                    static fn (PlatformCampaignContentData $platform): array => $platform->toArray(),
                    $result->platforms,
                ),
                'scores' => $result->scores->toArray(),
                'audience_fit_score' => $result->scores->audienceFitScore->value,
                'virality_score' => $result->scores->viralityScore->value,
                'roi_potential_score' => $result->scores->roiPotentialScore->value,
                'lead_quality_score' => $result->scores->leadQualityScore->value,
                'trend_relevance_score' => $result->scores->trendRelevanceScore->value,
                'overall_score_avg' => $result->scores->overallAverage,
                'success_probability_label' => $result->scores->successProbabilityLabel,
                'all_scores_pass' => $result->scores->allScoresPass,
                'iterations_required' => $result->iterationsRequired,
                'quality_warning' => $result->qualityWarning,
                'quality_warning_message' => $result->qualityWarningMessage,
                'optimization_suggestions' => $result->optimizationSuggestions,
                'research_sources' => $result->researchSources,
                'tavily_data_used' => $result->tavilyDataUsed,
                'ai_detection_risk' => $result->aiDetectionRisk,
                // A regenerated script is a new revision: the prior script and
                // video approvals must not survive it.
                'script_version' => $nextVersion,
                'approved_script_version' => null,
                'approved_storyboard_version' => null,
                'approved_snapshot_hash' => null,
                'approved_at' => null,
                'approved_by' => null,
                'video_approved_at' => null,
                'video_approved_by' => null,
                'video_approval_hash' => null,
                'status' => CampaignStatus::ScriptReview->value,
            ]);

            $scenes->replaceForCampaign($campaign->uuid, $result->scenes);
        });

        $audit->log(
            event: 'campaigns.ai.script_completed',
            subject: $campaign,
            properties: [
                'iterations_required' => $result->iterationsRequired,
                'all_scores_pass' => $result->scores->allScoresPass,
                'overall_score_avg' => $result->scores->overallAverage,
                'success_probability_label' => $result->scores->successProbabilityLabel,
                'provider' => $result->provider,
                'evaluator_provider' => $result->evaluatorProvider,
                'scene_count' => count($result->scenes),
            ],
            causer: $causer,
            logName: 'campaigns',
        );
    }

    /**
     * Runs once, after the last attempt fails. The row is only now parked as
     * failed — doing it earlier would make the idempotency guard skip every
     * retry.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('campaigns.generation.failed', [
            'uuid' => $this->campaignUuid,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        $campaign = app(CampaignRepositoryPort::class)->findByUuid($this->campaignUuid);

        if ($campaign === null || $campaign->status !== CampaignStatus::ScriptGenerating) {
            return;
        }

        app(CampaignRepositoryPort::class)->update($campaign->uuid, [
            'status' => CampaignStatus::Failed->value,
            'quality_warning' => true,
            'quality_warning_message' => 'Script generation failed. Retry when the provider is available.',
        ]);
    }
}
