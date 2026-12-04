<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Data;

use Modules\MortgageCompanies\Models\MortgageCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class MortgageCompanyData extends Data
{
    public function __construct(
        public string $uuid,
        public string $mortgageCompanyName,
        public ?string $address,
        public ?string $phone,
        public ?string $email,
        public ?string $website,
        public ?string $sourceUrl,
        public ?string $verifiedAt,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(MortgageCompany $mortgageCompany): self
    {
        $author = $mortgageCompany->relationLoaded('user') ? $mortgageCompany->user : null;

        return new self(
            uuid: $mortgageCompany->uuid,
            mortgageCompanyName: $mortgageCompany->mortgage_company_name,
            address: $mortgageCompany->address,
            phone: $mortgageCompany->phone,
            email: $mortgageCompany->email,
            website: $mortgageCompany->website,
            sourceUrl: $mortgageCompany->source_url,
            verifiedAt: $mortgageCompany->verified_at?->format('Y-m-d'),
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $mortgageCompany->created_at?->toIso8601String(),
            updatedAt: $mortgageCompany->updated_at?->toIso8601String(),
            deletedAt: $mortgageCompany->deleted_at?->toIso8601String(),
        );
    }
}
