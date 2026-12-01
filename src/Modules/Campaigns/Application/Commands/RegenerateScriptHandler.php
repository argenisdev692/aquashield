<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignGenerationDispatcherPort;
use Modules\Campaigns\Application\Ports\CampaignQuotaPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Data\GenerateCampaignData;
use Modules\Campaigns\Domain\Enums\CampaignAdFormat;
use Modules\Campaigns\Domain\Enums\CampaignBrandVoice;
use Modules\Campaigns\Domain\Enums\CampaignBusinessGoal;
use Modules\Campaigns\Domain\Enums\CampaignFunnelStage;
use Modules\Campaigns\Domain\Enums\CampaignLanguage;
use Modules\Campaigns\Domain\Enums\CampaignPlatform;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

/**
 * Re-runs the script/storyboard writer for an existing campaign. Used after a
 * failed run or when the reviewer wants a fresh draft. It is a paid text call,
 * so it goes through the daily quota and the state machine; asset approvals are
 * invalidated by the job's scene replacement/version bump.
 */
final readonly class RegenerateScriptHandler
{
    public function __construct(
        private CampaignWorkflow $workflow,
        private CampaignGenerationDispatcherPort $dispatcher,
        private CampaignQuotaPort $quota,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, object $causer): CampaignRecord
    {
        if (! in_array($campaign->status, [
            CampaignStatus::Draft,
            CampaignStatus::ScriptReview,
            CampaignStatus::ScriptApproved,
            CampaignStatus::AssetsReview,
            CampaignStatus::Completed,
            CampaignStatus::Failed,
        ], true)) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        $this->quota->assertCanGenerateScript($causer);

        if (in_array($campaign->status, [
            CampaignStatus::ScriptApproved,
            CampaignStatus::AssetsReview,
            CampaignStatus::Completed,
        ], true)) {
            $campaign = $this->workflow->transition($campaign, CampaignStatus::ScriptReview);
        }

        $campaign = $this->workflow->transition($campaign, CampaignStatus::ScriptGenerating);

        $this->dispatcher->dispatch(
            $campaign->uuid,
            new GenerateCampaignData(
                topic: $campaign->topic,
                provider: $campaign->provider ?? 'openai',
                language: ($campaign->language ?? CampaignLanguage::Spanish)->value,
                businessGoal: ($campaign->businessGoal ?? CampaignBusinessGoal::Leads)->value,
                brandVoice: ($campaign->brandVoice ?? CampaignBrandVoice::Professional)->value,
                funnelStage: ($campaign->funnelStage ?? CampaignFunnelStage::Bofu)->value,
                platform: ($campaign->platform ?? CampaignPlatform::Both)->value,
                adFormat: ($campaign->adFormat ?? CampaignAdFormat::Reel)->value,
                niche: $campaign->niche,
                audience: $campaign->audience,
                brief: $campaign->brief,
                service: $campaign->service,
                offer: $campaign->offer,
                additionalInstructions: $campaign->additionalInstructions,
                aspectRatio: $campaign->aspectRatio,
                targetDuration: $campaign->targetDuration,
                voiceId: $campaign->voiceId,
                generateImages: false,
            ),
            (int) $causer->getAuthIdentifier(),
        );

        $this->audit->log(
            event: 'campaigns.ai.script_regenerated',
            subject: $campaign,
            properties: ['script_version' => $campaign->scriptVersion],
            causer: $causer,
            logName: 'campaigns',
        );

        return $campaign;
    }
}
