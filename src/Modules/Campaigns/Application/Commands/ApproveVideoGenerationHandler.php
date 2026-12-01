<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignCostEstimator;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignApprovalRequiredException;
use Modules\Campaigns\Domain\Exceptions\CampaignConflictException;
use Modules\Campaigns\Domain\Exceptions\InvalidCampaignTransitionException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

/**
 * Gate 2: the user confirms the exact scene set, model, resolution, duration
 * and estimate shown in the dialog. The estimate hash makes the confirmation
 * version-aware — editing a prompt after the dialog opened invalidates it.
 */
final readonly class ApproveVideoGenerationHandler
{
    public function __construct(
        private CampaignRepositoryPort $campaigns,
        private CampaignSceneRepositoryPort $scenes,
        private CampaignCostEstimator $estimator,
        private CampaignWorkflow $workflow,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, string $expectedHash, object $causer): CampaignRecord
    {
        if (! $campaign->isScriptApproved()) {
            throw CampaignApprovalRequiredException::forAction('generate video clips');
        }

        if (! in_array($campaign->status, [CampaignStatus::AssetsReview, CampaignStatus::Completed, CampaignStatus::Failed], true)) {
            throw InvalidCampaignTransitionException::between($campaign->status, CampaignStatus::VideoGenerationPending);
        }

        if ($campaign->status === CampaignStatus::Completed) {
            $campaign = $this->workflow->transition($campaign, CampaignStatus::AssetsReview);
        }

        $scenes = $this->scenes->forCampaign($campaign->uuid);

        if ($scenes->isEmpty() || $scenes->contains(static fn ($scene): bool => ! $scene->isReadyForVideo())) {
            throw CampaignApprovalRequiredException::forAction('generate video clips');
        }

        $estimate = $this->estimator->estimate($campaign, $scenes);

        if ($expectedHash !== '' && ! hash_equals($estimate->hash, $expectedHash)) {
            throw CampaignConflictException::forUuid($campaign->uuid);
        }

        $approved = $this->campaigns->update($campaign->uuid, [
            'video_approved_at' => now(),
            'video_approved_by' => $causer->getAuthIdentifier(),
            'video_approval_hash' => $estimate->hash,
            'estimated_cost_minor' => $estimate->estimatedCostMinor,
        ]);

        $approved = $this->workflow->transition($approved, CampaignStatus::VideoGenerationPending);

        $this->audit->log(
            event: 'campaigns.video_approved',
            subject: $approved,
            properties: [
                'scene_count' => $estimate->sceneCount,
                'estimated_cost_minor' => $estimate->estimatedCostMinor,
                'hash' => $estimate->hash,
            ],
            causer: $causer,
            logName: 'campaigns',
        );

        return $approved;
    }
}
