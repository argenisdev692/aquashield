<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignMediaDispatcherPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignCostEstimator;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignApprovalRequiredException;
use Modules\Campaigns\Domain\Exceptions\CampaignConflictException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

final readonly class RequestVideoGenerationHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private CampaignCostEstimator $estimator,
        private CampaignMediaDispatcherPort $dispatcher,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, object $causer): int
    {
        if (! $campaign->isScriptApproved() || $campaign->videoApprovedAt === null) {
            throw CampaignApprovalRequiredException::forAction('generate video clips');
        }

        if (! in_array($campaign->status, [CampaignStatus::VideoGenerationPending, CampaignStatus::VideoGenerating], true)) {
            throw CampaignApprovalRequiredException::forAction('generate video clips');
        }

        $scenes = $this->scenes->forCampaign($campaign->uuid);
        $estimate = $this->estimator->estimate($campaign, $scenes);

        if ($campaign->videoApprovalHash !== null && ! hash_equals($campaign->videoApprovalHash, $estimate->hash)) {
            throw CampaignConflictException::forUuid($campaign->uuid);
        }

        $pending = $scenes->filter(static fn ($scene): bool => $scene->video === null && $scene->isReadyForVideo());

        foreach ($pending as $scene) {
            $this->dispatcher->video($campaign->uuid, $scene->uuid, (int) $causer->getAuthIdentifier());
        }

        $this->audit->log(
            event: 'campaigns.video.requested',
            subject: $campaign,
            properties: ['scene_count' => $pending->count()],
            causer: $causer,
            logName: 'campaigns',
        );

        return $pending->count();
    }
}
