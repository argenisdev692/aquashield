<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Models\CampaignRecord;

/**
 * A content edit is a new script revision: the version is bumped and every
 * approval (script and video) is revoked. Scenes are covered by the same
 * version, so a storyboard edit invalidates a stale sign-off too.
 */
final readonly class ReviseScriptHandler
{
    public function __construct(
        private CampaignRepositoryPort $campaigns,
        private CampaignWorkflow $workflow,
    ) {}

    public function handle(CampaignRecord $campaign): CampaignRecord
    {
        $revised = $this->campaigns->update($campaign->uuid, [
            'script_version' => $campaign->scriptVersion + 1,
            'approved_script_version' => null,
            'approved_storyboard_version' => null,
            'approved_snapshot_hash' => null,
            'approved_at' => null,
            'approved_by' => null,
            'video_approved_at' => null,
            'video_approved_by' => null,
            'video_approval_hash' => null,
        ]);

        if ($revised->status !== CampaignStatus::ScriptReview) {
            return $this->workflow->transition($revised, CampaignStatus::ScriptReview);
        }

        return $revised;
    }
}
