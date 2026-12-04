<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Data;

use Modules\ContactSupport\Models\ContactSupport;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One line of the header menu: who and what about, nothing to contact them with. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ContactSupportPreviewData extends Data
{
    public function __construct(
        public string $uuid,
        public string $fullName,
        public string $subject,
        public ?string $createdAt,
    ) {}

    public static function fromModel(ContactSupport $contactSupport): self
    {
        return new self(
            uuid: $contactSupport->uuid,
            fullName: trim($contactSupport->first_name.' '.$contactSupport->last_name),
            subject: $contactSupport->subject,
            createdAt: $contactSupport->created_at?->toIso8601String(),
        );
    }
}
