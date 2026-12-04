<?php

declare(strict_types=1);

namespace Modules\AllianceCompanies\Data;

use Modules\AllianceCompanies\Models\AllianceCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class AllianceCompanyData extends Data
{
    public function __construct(
        public string $uuid,
        public string $allianceCompanyName,
        public ?string $address,
        public ?string $phone,
        public ?string $email,
        public ?string $website,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(AllianceCompany $allianceCompany): self
    {
        $author = $allianceCompany->relationLoaded('user') ? $allianceCompany->user : null;

        return new self(
            uuid: $allianceCompany->uuid,
            allianceCompanyName: $allianceCompany->alliance_company_name,
            address: $allianceCompany->address,
            phone: $allianceCompany->phone,
            email: $allianceCompany->email,
            website: $allianceCompany->website,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $allianceCompany->created_at?->toIso8601String(),
            updatedAt: $allianceCompany->updated_at?->toIso8601String(),
            deletedAt: $allianceCompany->deleted_at?->toIso8601String(),
        );
    }
}
