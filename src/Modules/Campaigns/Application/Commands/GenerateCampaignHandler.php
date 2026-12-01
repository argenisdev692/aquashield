<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Illuminate\Database\QueryException;
use Modules\Campaigns\Application\Ports\CampaignGenerationDispatcherPort;
use Modules\Campaigns\Application\Ports\CampaignQuotaPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Data\GenerateCampaignData;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

/**
 * Step 2 entry point: persists a `script_generating` placeholder row and hands
 * off to the asynchronous quality loop.
 *
 * Idempotency has two layers: a fast lookup by `brief_hash`, and a partial
 * unique index on `(created_by, brief_hash) WHERE status = 'script_generating'`.
 * The index is the authority — a concurrent double submit loses the insert
 * race and is folded back onto the row the other request created.
 */
final readonly class GenerateCampaignHandler
{
    public function __construct(
        private CampaignRepositoryPort $campaigns,
        private CampaignGenerationDispatcherPort $dispatcher,
        private CampaignQuotaPort $quota,
        private AuditPort $audit,
    ) {}

    #[\NoDiscard]
    public function handle(GenerateCampaignData $data, object $causer): CampaignRecord
    {
        $createdBy = (int) $causer->getAuthIdentifier();
        $briefHash = hash('sha256', mb_strtolower(trim($data->brief ?? $data->topic)));

        $inFlight = $this->campaigns->findInFlight($createdBy, $briefHash);

        if ($inFlight !== null) {
            return $inFlight;
        }

        $this->quota->assertCanGenerateScript($causer);

        try {
            $campaign = $this->campaigns->create([
                'niche' => $data->niche,
                'topic' => $data->topic,
                'brief' => $data->brief,
                'brief_hash' => $briefHash,
                'service' => $data->service,
                'offer' => $data->offer,
                'additional_instructions' => $data->additionalInstructions,
                'aspect_ratio' => $data->aspectRatio,
                'target_duration' => $data->targetDuration,
                'voice_id' => $data->voiceId,
                'angle' => $data->angle,
                'hook' => $data->hook,
                'key_trend' => $data->keyTrend,
                'audience' => $data->audience,
                'business_goal' => $data->businessGoal,
                'brand_voice' => $data->brandVoice,
                'funnel_stage' => $data->funnelStage,
                'platform' => $data->platform,
                'ad_format' => $data->adFormat,
                'language' => $data->language,
                'provider' => $data->provider,
                'status' => 'script_generating',
                'created_by' => $createdBy,
            ]);
        } catch (QueryException $exception) {
            // The partial unique index is the concurrency guard. If the insert
            // lost the race, the winning row is already there.
            $winner = $this->campaigns->findInFlight($createdBy, $briefHash);

            if ($winner !== null) {
                return $winner;
            }

            throw $exception;
        }

        $this->dispatcher->dispatch($campaign->uuid, $data, $createdBy);

        $this->audit->log(
            event: 'campaigns.ai.generation_started',
            subject: $campaign,
            properties: [
                'provider' => $data->provider,
                'topic' => $data->topic,
                'funnel_stage' => $data->funnelStage,
                'platform' => $data->platform,
                'ad_format' => $data->adFormat,
                'generate_images' => false,
            ],
            causer: $causer,
            logName: 'campaigns',
        );

        return $campaign;
    }
}
