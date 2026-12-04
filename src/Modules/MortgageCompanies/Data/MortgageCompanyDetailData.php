<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Data;

use Modules\MortgageCompanies\Models\MortgageCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `mortgageCompany` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class MortgageCompanyDetailData extends Data
{
    public function __construct(public MortgageCompanyData $data) {}

    public static function fromModel(MortgageCompany $mortgageCompany): self
    {
        return new self(MortgageCompanyData::fromModel($mortgageCompany));
    }
}
