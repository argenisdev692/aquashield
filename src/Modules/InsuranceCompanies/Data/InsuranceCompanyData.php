<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Data;

use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class InsuranceCompanyData extends Data
{
    public function __construct(
        public string $uuid,
        public string $insuranceCompanyName,
        public ?string $address,
        public ?string $phone,
        public ?string $email,
        public ?string $website,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(InsuranceCompany $insuranceCompany): self
    {
        $author = $insuranceCompany->relationLoaded('user') ? $insuranceCompany->user : null;

        return new self(
            uuid: $insuranceCompany->uuid,
            insuranceCompanyName: $insuranceCompany->insurance_company_name,
            address: $insuranceCompany->address,
            phone: $insuranceCompany->phone,
            email: $insuranceCompany->email,
            website: $insuranceCompany->website,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $insuranceCompany->created_at?->toIso8601String(),
            updatedAt: $insuranceCompany->updated_at?->toIso8601String(),
            deletedAt: $insuranceCompany->deleted_at?->toIso8601String(),
        );
    }
}
