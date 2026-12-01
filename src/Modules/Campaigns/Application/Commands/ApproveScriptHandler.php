<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignAdFormat;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\InvalidCampaignTransitionException;
use Modules\Campaigns\Domain\Exceptions\InvalidStoryboardException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

/**
 * Gate 1: a human read the exact revision and authorised the billed asset
 * work. The stored value is the revision, never a bare boolean — a later edit
 * bumps the version and closes the gate again.
 */
final readonly class ApproveScriptHandler
{
    public function __construct(
        private CampaignRepositoryPort $campaigns,
        private CampaignSceneRepositoryPort $scenes,
        private CampaignWorkflow $workflow,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, ?object $causer = null): CampaignRecord
    {
        if ($campaign->isScriptApproved()) {
            return $campaign;
        }

        if (! in_array($campaign->status, [CampaignStatus::ScriptReview, CampaignStatus::ScriptApproved], true)) {
            throw InvalidCampaignTransitionException::between($campaign->status, CampaignStatus::ScriptApproved);
        }

        $scenes = $this->scenes->forCampaign($campaign->uuid);

        if (in_array($campaign->adFormat, [CampaignAdFormat::Reel, CampaignAdFormat::Story], true) && $scenes->isEmpty()) {
            throw InvalidStoryboardException::reason('a video format needs at least one scene before approval.');
        }

        $snapshot = hash('sha256', (string) json_encode([
            'script' => $campaign->scriptSnapshot(),
            'scenes' => $scenes->map(static fn ($scene): array => [
                'number' => $scene->sceneNumber,
                'start' => $scene->startTime,
                'end' => $scene->endTime,
                'voiceover' => $scene->voiceover,
                'image_prompt' => $scene->imagePrompt,
                'video_prompt' => $scene->videoPrompt,
                'on_screen_text' => $scene->onScreenText,
                'transition' => $scene->transition,
            ])->all(),
        ]));

        $approved = $this->campaigns->update($campaign->uuid, [
            'approved_script_version' => $campaign->scriptVersion,
            'approved_storyboard_version' => $campaign->scriptVersion,
            'approved_snapshot_hash' => $snapshot,
            'approved_at' => now(),
            'approved_by' => $causer?->getAuthIdentifier(),
        ]);

        $approved = $this->workflow->transition($approved, CampaignStatus::ScriptApproved);

        $this->audit->log(
            event: 'campaigns.script_approved',
            subject: $approved,
            properties: [
                'script_version' => $approved->scriptVersion,
                'scene_count' => $scenes->count(),
                'snapshot_hash' => $snapshot,
            ],
            causer: $causer,
            logName: 'campaigns',
        );

        return $approved;
    }
}
