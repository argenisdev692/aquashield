<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Modules\Portfolios\Models\ProjectType;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `projectType` prop of the show and edit screens, and the API detail body. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ProjectTypeDetailData extends Data
{
    public function __construct(public ProjectTypeData $data) {}

    public static function fromModel(ProjectType $type): self
    {
        return new self(ProjectTypeData::fromModel($type));
    }
}
