<?php

declare(strict_types=1);

namespace Modules\Claims\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Claims\Models\Claim;

/** Tells the company mailbox and the administrators that a claim was filed. */
final class ClaimOfficeNotificationMail extends Mailable
{
    public function __construct(
        public string $reference,
        public string $claimant,
        public string $propertyAddress,
        public string $damageType,
        public string $referrer,
        public string $url,
    ) {}

    public static function of(Claim $claim): self
    {
        return new self(
            $claim->claim_internal_id,
            trim($claim->customer?->first_name.' '.$claim->customer?->last_name),
            $claim->property->addressLine(),
            (string) $claim->typeDamage->type_damage_name,
            trim($claim->referrer->first_name.' '.$claim->referrer->last_name),
            route('claims.show', ['uuid' => $claim->uuid]),
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New claim '.$this->reference);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.claims.office-notification');
    }
}
