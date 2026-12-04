<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Data;

use Modules\ContactSupport\Models\ContactSupport;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One inbox row. The message body and phone stay on the detail screen. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ContactSupportData extends Data
{
    public function __construct(
        public string $uuid,
        public string $fullName,
        public string $email,
        public string $subject,
        public bool $isRead,
        public ?string $createdAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(ContactSupport $contactSupport): self
    {
        return new self(
            uuid: $contactSupport->uuid,
            fullName: trim($contactSupport->first_name.' '.$contactSupport->last_name),
            email: $contactSupport->email,
            subject: $contactSupport->subject,
            isRead: $contactSupport->readed,
            createdAt: $contactSupport->created_at?->toIso8601String(),
            deletedAt: $contactSupport->deleted_at?->toIso8601String(),
        );
    }
}
