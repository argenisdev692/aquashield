<?php

declare(strict_types=1);

namespace Modules\Claims\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;
use Modules\Claims\Models\Claim;
use Modules\Customers\Models\Customer;

/** Tells a signer that the claim was filed and hands them the agreement. */
final class ClaimCustomerNotificationMail extends Mailable
{
    public function __construct(
        public string $firstName,
        public string $reference,
        public string $propertyAddress,
        public string $damageType,
        private readonly ?string $pdf = null,
    ) {}

    public static function of(Claim $claim, Customer $customer, ?string $pdf = null): self
    {
        return new self(
            $customer->first_name,
            $claim->claim_internal_id,
            $claim->property->addressLine(),
            (string) $claim->typeDamage->type_damage_name,
            $pdf,
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your claim '.$this->reference.' has been registered');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.claims.customer-notification', with: ['hasDocument' => $this->pdf !== null]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $pdf = $this->pdf;

        if ($pdf === null) {
            return [];
        }

        return [
            Attachment::fromData(static fn (): string => $pdf, 'claim-'.Str::slug($this->reference).'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
