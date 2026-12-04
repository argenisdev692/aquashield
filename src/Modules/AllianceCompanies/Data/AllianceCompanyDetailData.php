<?php

declare(strict_types=1);

namespace Modules\AllianceCompanies\Data;

use Modules\AllianceCompanies\Models\AllianceCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `allianceCompany` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AllianceCompanyDetailData extends Data
{
    public function __construct(public AllianceCompanyData $data) {}

    public static function fromModel(AllianceCompany $allianceCompany): self
    {
        return new self(AllianceCompanyData::fromModel($allianceCompany));
    }
}
