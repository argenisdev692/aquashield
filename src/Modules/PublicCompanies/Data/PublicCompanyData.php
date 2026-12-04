<?php

declare(strict_types=1);

namespace Modules\PublicCompanies\Data;

use Modules\PublicCompanies\Models\PublicCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class PublicCompanyData extends Data
{
    public function __construct(
        public string $uuid,
        public string $publicCompanyName,
        public ?string $unit,
        public ?string $address,
        public ?string $phone,
        public ?string $email,
        public ?string $website,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(PublicCompany $publicCompany): self
    {
        $author = $publicCompany->relationLoaded('user') ? $publicCompany->user : null;

        return new self(
            uuid: $publicCompany->uuid,
            publicCompanyName: $publicCompany->public_company_name,
            unit: $publicCompany->unit,
            address: $publicCompany->address,
            phone: $publicCompany->phone,
            email: $publicCompany->email,
            website: $publicCompany->website,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $publicCompany->created_at?->toIso8601String(),
            updatedAt: $publicCompany->updated_at?->toIso8601String(),
            deletedAt: $publicCompany->deleted_at?->toIso8601String(),
        );
    }
}
