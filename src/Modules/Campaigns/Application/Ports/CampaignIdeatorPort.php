<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

use Laravel\Ai\Responses\StreamableAgentResponse;
use Modules\Campaigns\Data\CampaignTopicIdeaData;
use Modules\Campaigns\Data\SuggestCampaignTopicsData;

/**
 * Step 1: exactly 10 Meta Ads lead-gen campaign angle candidates for a niche,
 * each pre-classified into a TOFU/MOFU/BOFU/LOYALTY funnel stage. Read-only —
 * the caller picks one and feeds it into {@see CampaignGeneratorPort}.
 */
interface CampaignIdeatorPort
{
    /**
     * @return list<CampaignTopicIdeaData>
     */
    public function suggestTopics(SuggestCampaignTopicsData $data, ?object $causer = null): array;

    /**
     * Same research + prompt as {@see self::suggestTopics()}, streamed token
     * by token for the wizard preview. Nothing is stored.
     */
    public function streamTopics(SuggestCampaignTopicsData $data): StreamableAgentResponse;
}
