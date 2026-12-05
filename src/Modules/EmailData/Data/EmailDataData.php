<?php

declare(strict_types=1);

namespace Modules\EmailData\Data;

use Modules\EmailData\Models\EmailData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class EmailDataData extends Data
{
    public function __construct(
        public string $uuid,
        public string $email,
        public ?string $phone,
        public ?string $type,
        public ?string $description,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(EmailData $emailData): self
    {
        $author = $emailData->relationLoaded('user') ? $emailData->user : null;

        return new self(
            uuid: $emailData->uuid,
            email: $emailData->email,
            phone: $emailData->phone,
            type: $emailData->type,
            description: $emailData->description,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $emailData->created_at?->toIso8601String(),
            updatedAt: $emailData->updated_at?->toIso8601String(),
            deletedAt: $emailData->deleted_at?->toIso8601String(),
        );
    }
}
