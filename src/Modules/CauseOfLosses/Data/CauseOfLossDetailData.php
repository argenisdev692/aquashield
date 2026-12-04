<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Data;

use Modules\CauseOfLosses\Models\CauseOfLoss;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `causeOfLoss` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CauseOfLossDetailData extends Data
{
    public function __construct(public CauseOfLossData $data) {}

    public static function fromModel(CauseOfLoss $causeOfLoss): self
    {
        return new self(CauseOfLossData::fromModel($causeOfLoss));
    }
}
