<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Data;

use Modules\ClaimStatuses\Models\ClaimStatus;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `claimStatus` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimStatusDetailData extends Data
{
    public function __construct(public ClaimStatusData $data) {}

    public static function fromModel(ClaimStatus $claimStatus): self
    {
        return new self(ClaimStatusData::fromModel($claimStatus));
    }
}
