<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignApprovalRequiredException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

/**
 * Marks a reviewed campaign as `published`. Requiring the approval here closes
 * the loop Gate 1 opens: a draft that nobody signed off can no longer be
 * published by posting its UUID to this route.
 */
final readonly class PublishCampaignHandler
{
    public function __construct(
        private CampaignRepositoryPort $campaigns,
        private CampaignWorkflow $workflow,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, ?object $causer = null): CampaignRecord
    {
        if (! $campaign->isScriptApproved()) {
            throw CampaignApprovalRequiredException::forAction('publish it');
        }

        $published = $this->campaigns->update($campaign->uuid, ['published_at' => now()]);
        $published = $this->workflow->transition($published, CampaignStatus::Published);

        $this->audit->log(
            event: 'campaigns.published',
            subject: $published,
            properties: ['all_scores_pass' => $published->allScoresPass],
            causer: $causer,
            logName: 'campaigns',
        );

        return $published;
    }
}
