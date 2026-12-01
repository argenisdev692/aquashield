<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Quota;

use Illuminate\Support\Facades\Cache;
use Modules\Campaigns\Application\Ports\CampaignQuotaPort;
use Modules\Campaigns\Domain\Exceptions\CampaignQuotaExceededException;

/**
 * Cache-backed daily counters. The cache store is Redis in production, so
 * `increment` is atomic across workers; the local/database store still
 * serialises increments.
 */
final readonly class CacheCampaignQuota implements CampaignQuotaPort
{
    public function assertCanGenerateScript(object $causer): void
    {
        $this->consume('script', $causer, 1, (int) config('ai.campaigns.daily_generations', 10));
    }

    public function assertCanGenerateAssets(object $causer, int $count = 1): void
    {
        $this->consume('assets', $causer, max(1, $count), (int) config('ai.campaigns.daily_assets', 100));
    }

    private function consume(string $stage, object $causer, int $count, int $limit): void
    {
        $userId = $causer->getAuthIdentifier();

        if ($userId === null || $limit <= 0) {
            return;
        }

        $key = sprintf('campaigns:quota:%s:%s:%s', $stage, (string) $userId, now()->toDateString());

        Cache::add($key, 0, now()->endOfDay());
        $used = (int) Cache::increment($key, $count);

        if ($used > $limit) {
            Cache::decrement($key, $count);

            throw CampaignQuotaExceededException::forStage($stage, $limit);
        }
    }
}
