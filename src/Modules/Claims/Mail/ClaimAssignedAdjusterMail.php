<?php

declare(strict_types=1);

namespace Modules\Claims\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;
use Modules\Claims\Models\Claim;

/**
 * Tells a public adjuster about the claim assigned to them. The adjuster has no
 * claim screen, so the e-mail carries what they work with.
 */
final class ClaimAssignedAdjusterMail extends Mailable
{
    public function __construct(
        public string $adjusterFirstName,
        public string $reference,
        public string $claimant,
        public string $propertyAddress,
        public string $damageType,
        public string $insuranceCompany,
        public string $policyNumber,
        public string $claimNumber,
        public string $dateOfLoss,
        private readonly ?string $pdf = null,
    ) {}

    public static function of(Claim $claim, User $adjuster, ?string $pdf): self
    {
        return new self(
            (string) $adjuster->first_name,
            $claim->claim_internal_id,
            trim($claim->customer?->first_name.' '.$claim->customer?->last_name),
            $claim->property->addressLine(),
            (string) $claim->typeDamage->type_damage_name,
            (string) $claim->insuranceCompany?->insurance_company_name,
            $claim->policy_number,
            (string) $claim->claim_number,
            (string) $claim->date_of_loss?->format('m/d/Y'),
            $pdf,
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Claim '.$this->reference.' has been assigned to you');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.claims.assigned-adjuster', with: ['hasDocument' => $this->pdf !== null]);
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
