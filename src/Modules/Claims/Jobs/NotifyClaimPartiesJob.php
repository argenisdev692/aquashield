<?php

declare(strict_types=1);

namespace Modules\Claims\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Modules\Claims\Models\Claim;
use Shared\Domain\Ports\AuditPort;

/**
 * Splits the announcement of a claim into one job per e-mail, so a retry of one
 * never sends another twice. Payloads carry uuids only.
 */
#[Tries(3)]
#[Timeout(30)]
#[Backoff(60)]
final class NotifyClaimPartiesJob implements ShouldQueue
{
    use Queueable;

    /** Consumed by `worker-emails`. */
    public const string QUEUE = 'emails';

    public function __construct(
        public string $claimUuid,
        public bool $toOffice = true,
    ) {
        $this->onQueue(self::QUEUE);
    }

    public function handle(): void
    {
        $claim = Claim::query()->where('uuid', $this->claimUuid)->first();

        if ($claim === null) {
            return;
        }

        // The signers: owner, co-owners and additional signers of the property.
        foreach ($claim->contacts() as $customer) {
            SendClaimNotificationJob::dispatch($claim->uuid, $customer->uuid);
        }

        if ($this->toOffice) {
            SendClaimNotificationJob::dispatch($claim->uuid);
        }
    }

    public function failed(): void
    {
        $claim = Claim::query()->where('uuid', $this->claimUuid)->first();

        if ($claim !== null) {
            app(AuditPort::class)->log('claim.notification_failed', $claim, [], null, 'claim');
        }
    }
}
