<?php

declare(strict_types=1);

namespace Modules\Claims\Data;

use Modules\Claims\Models\ClaimAlliance;
use Shared\Application\DTOs\SelectOptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimAllianceData extends Data
{
    public function __construct(
        public SelectOptionData $allianceCompany,
        public string $assignmentDate,
    ) {}

    public static function fromModel(ClaimAlliance $row): self
    {
        return new self(
            allianceCompany: new SelectOptionData($row->allianceCompany->uuid, $row->allianceCompany->alliance_company_name),
            assignmentDate: $row->assignment_date->format('Y-m-d'),
        );
    }
}
