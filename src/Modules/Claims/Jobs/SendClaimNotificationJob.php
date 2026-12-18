<?php

declare(strict_types=1);

namespace Modules\Claims\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use Modules\Claims\Mail\ClaimCustomerNotificationMail;
use Modules\Claims\Mail\ClaimOfficeNotificationMail;
use Modules\Claims\Models\Claim;
use Modules\Claims\Support\ClaimDocuments;
use Modules\Customers\Models\Customer;
use Shared\Infrastructure\Mail\MailInterface;
use Shared\Infrastructure\Mail\OfficeMailRecipients;

/**
 * One e-mail about a claim: to a signer, with the agreement when there is one,
 * or with no customer to the office (company mailbox and administrators).
 */
#[Tries(3)]
#[Timeout(60)]
#[Backoff(60)]
final class SendClaimNotificationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $claimUuid,
        public ?string $customerUuid = null,
    ) {
        $this->onQueue(NotifyClaimPartiesJob::QUEUE);
    }

    public function handle(MailInterface $mail): void
    {
        $claim = Claim::query()->where('uuid', $this->claimUuid)->first();

        // Deleted before the worker reached it: there is nothing to announce.
        if ($claim === null) {
            return;
        }

        if ($this->customerUuid === null) {
            $this->toOffice($claim, $mail);

            return;
        }

        $customer = Customer::query()->where('uuid', $this->customerUuid)->first();

        if ($customer === null || filter_var($customer->email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        // Resolved only when there is a file, so an e-mail without one needs no store.
        $path = $claim->agreements()->first()?->full_pdf_path;
        $pdf = $path === null ? null : app(ClaimDocuments::class)->read($path);

        $mail->send($customer->email, ClaimCustomerNotificationMail::of($claim, $customer, $pdf));
    }

    private function toOffice(Claim $claim, MailInterface $mail): void
    {
        $recipients = OfficeMailRecipients::resolve();

        if ($recipients === null) {
            Log::warning('claims.notification_without_office_recipient');

            return;
        }

        $mail->send([$recipients->to, ...$recipients->cc], ClaimOfficeNotificationMail::of($claim));
    }
}
