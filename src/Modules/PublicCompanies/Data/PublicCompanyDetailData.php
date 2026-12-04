<?php

declare(strict_types=1);

namespace Modules\PublicCompanies\Data;

use Modules\PublicCompanies\Models\PublicCompany;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `publicCompany` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PublicCompanyDetailData extends Data
{
    public function __construct(public PublicCompanyData $data) {}

    public static function fromModel(PublicCompany $publicCompany): self
    {
        return new self(PublicCompanyData::fromModel($publicCompany));
    }
}
