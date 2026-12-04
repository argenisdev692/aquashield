<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Data;

use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `company` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class InsuranceCompanyDetailData extends Data
{
    public function __construct(public InsuranceCompanyData $data) {}

    public static function fromModel(InsuranceCompany $insuranceCompany): self
    {
        return new self(InsuranceCompanyData::fromModel($insuranceCompany));
    }
}
