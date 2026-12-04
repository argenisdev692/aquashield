<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use Modules\ContactSupport\Mail\NewContactMessageMail;
use Modules\ContactSupport\Models\ContactSupport;
use Shared\Domain\Ports\CompanyBrandingPort;
use Shared\Infrastructure\Mail\MailInterface;

/**
 * Tells the company mailbox that a message is waiting. The payload is only the
 * uuid, so no visitor data sits in the jobs table.
 */
#[Tries(3)]
#[Timeout(30)]
#[Backoff(60)]
final class NotifyOfficeOfContactMessageJob implements ShouldQueue
{
    use Queueable;

    /** Consumed by `worker-emails`. */
    public const string QUEUE = 'emails';

    public function __construct(public string $uuid)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(CompanyBrandingPort $company, MailInterface $mail): void
    {
        // Deleted before the worker reached it: there is nothing to announce.
        if (ContactSupport::query()->where('uuid', $this->uuid)->doesntExist()) {
            return;
        }

        // The Company Data e-mail, or MAIL_FROM_ADDRESS while it is empty.
        $to = $company->data()['support_email'] ?? null;

        if (! is_string($to) || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            Log::warning('contact_support.notification_without_recipient');

            return;
        }

        $mail->send($to, new NewContactMessageMail($this->uuid));
    }
}
