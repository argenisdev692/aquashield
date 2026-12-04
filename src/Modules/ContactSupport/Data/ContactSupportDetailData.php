<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Data;

use Modules\ContactSupport\Models\ContactSupport;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One message in full. The consent IP and user agent are deliberately absent:
 * they are legal evidence, not something the inbox needs to show.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class ContactSupportDetailData extends Data
{
    public function __construct(
        public string $uuid,
        public string $fullName,
        public string $email,
        public string $phone,
        public string $subject,
        public string $message,
        public bool $isRead,
        public bool $smsConsent,
        public ?string $smsConsentAt,
        public ?string $smsConsentSource,
        public ?string $consentTextVersion,
        public ?string $createdAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(ContactSupport $contactSupport): self
    {
        return new self(
            uuid: $contactSupport->uuid,
            fullName: trim($contactSupport->first_name.' '.$contactSupport->last_name),
            email: $contactSupport->email,
            phone: $contactSupport->phone,
            subject: $contactSupport->subject,
            message: $contactSupport->message,
            isRead: $contactSupport->readed,
            smsConsent: $contactSupport->sms_consent,
            smsConsentAt: $contactSupport->sms_consent_at?->toIso8601String(),
            smsConsentSource: $contactSupport->sms_consent_source,
            consentTextVersion: $contactSupport->consent_text_version,
            createdAt: $contactSupport->created_at?->toIso8601String(),
            deletedAt: $contactSupport->deleted_at?->toIso8601String(),
        );
    }
}
