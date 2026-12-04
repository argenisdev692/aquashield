<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Data;

use Modules\ServiceCategories\Models\ServiceCategory;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `serviceCategory` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ServiceCategoryDetailData extends Data
{
    public function __construct(public ServiceCategoryData $data) {}

    public static function fromModel(ServiceCategory $serviceCategory): self
    {
        return new self(ServiceCategoryData::fromModel($serviceCategory));
    }
}
