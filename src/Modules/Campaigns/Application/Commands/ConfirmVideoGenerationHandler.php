<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Models\CampaignRecord;

/**
 * The combined "Generate Video Clips" action: approve the exact estimate if it
 * is not already approved, then enqueue the missing scene jobs. Repeated
 * clicks with the same hash are idempotent.
 */
final readonly class ConfirmVideoGenerationHandler
{
    public function __construct(
        private ApproveVideoGenerationHandler $approve,
        private RequestVideoGenerationHandler $request,
    ) {}

    public function handle(CampaignRecord $campaign, string $expectedHash, object $causer): int
    {
        $alreadyApproved = $campaign->videoApprovedAt !== null
            && $campaign->videoApprovalHash !== null
            && hash_equals($campaign->videoApprovalHash, $expectedHash);

        $reopensGate = in_array($campaign->status, [CampaignStatus::AssetsReview, CampaignStatus::Completed, CampaignStatus::Failed], true);

        if (! $alreadyApproved || $reopensGate) {
            $campaign = $this->approve->handle($campaign, $expectedHash, $causer);
        }

        return $this->request->handle($campaign, $causer);
    }
}
