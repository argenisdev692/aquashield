<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignMediaDispatcherPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignApprovalRequiredException;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Exceptions\CampaignSceneNotFoundException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

/**
 * Dispatches one scene asset only after Gate 1. The job repeats the approval
 * check, so a stale queue entry cannot bypass it either.
 */
final readonly class RequestSceneAssetHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private CampaignMediaDispatcherPort $dispatcher,
        private CampaignWorkflow $workflow,
        private AuditPort $audit,
    ) {}

    public function handle(
        CampaignRecord $campaign,
        string $sceneUuid,
        CampaignAssetType $type,
        bool $force,
        object $causer,
    ): void {
        if (! $campaign->isScriptApproved()) {
            throw CampaignApprovalRequiredException::forAction('generate assets');
        }

        if (! in_array($campaign->status, [
            CampaignStatus::ScriptApproved,
            CampaignStatus::AssetsGenerating,
            CampaignStatus::AssetsReview,
            CampaignStatus::Completed,
            CampaignStatus::Failed,
        ], true)) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        if ($campaign->status === CampaignStatus::Failed) {
            $campaign = $this->workflow->transition($campaign, CampaignStatus::AssetsGenerating);
        }

        $scene = $this->scenes->findByUuid($sceneUuid);

        if ($scene === null || $scene->campaignUuid !== $campaign->uuid) {
            throw CampaignSceneNotFoundException::forUuid($sceneUuid);
        }

        $causerId = (int) $causer->getAuthIdentifier();

        match ($type) {
            CampaignAssetType::Image => $this->dispatcher->image($campaign->uuid, $sceneUuid, $force, $causerId),
            CampaignAssetType::Voiceover => $this->dispatcher->voiceover($campaign->uuid, $sceneUuid, $force, $causerId),
            default => throw new \InvalidArgumentException('Only image and voiceover assets can be requested one scene at a time.'),
        };

        $this->audit->log(
            event: 'campaigns.asset.requested',
            subject: $campaign,
            properties: ['scene_uuid' => $sceneUuid, 'type' => $type->value, 'force' => $force],
            causer: $causer,
            logName: 'campaigns',
        );
    }
}
