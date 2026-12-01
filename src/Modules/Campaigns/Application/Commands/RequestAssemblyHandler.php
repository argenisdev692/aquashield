<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignMediaDispatcherPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

final readonly class RequestAssemblyHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private CampaignWorkflow $workflow,
        private CampaignMediaDispatcherPort $dispatcher,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, object $causer): void
    {
        if (! $this->scenes->allHaveVideo($campaign->uuid)) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        if ($campaign->status === CampaignStatus::Completed) {
            $campaign = $this->workflow->transition($campaign, CampaignStatus::AssemblyPending);
        }

        if ($campaign->status === CampaignStatus::Failed) {
            $campaign = $this->workflow->transition($campaign, CampaignStatus::AssemblyPending);
        }

        if ($campaign->status === CampaignStatus::VideoGenerationPending) {
            $campaign = $this->workflow->transition($campaign, CampaignStatus::VideoGenerating);
            $campaign = $this->workflow->transition($campaign, CampaignStatus::AssemblyPending);
        }

        if ($campaign->status !== CampaignStatus::AssemblyPending) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        $this->dispatcher->assemble($campaign->uuid, (int) $causer->getAuthIdentifier());

        $this->audit->log(
            event: 'campaigns.assembly.requested',
            subject: $campaign,
            properties: [],
            causer: $causer,
            logName: 'campaigns',
        );
    }
}
