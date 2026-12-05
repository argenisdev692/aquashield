<?php

declare(strict_types=1);

namespace Modules\Products\Data;

use Modules\Products\Models\CategoryProduct;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `categoryProduct` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CategoryProductDetailData extends Data
{
    public function __construct(public CategoryProductData $data) {}

    public static function fromModel(CategoryProduct $categoryProduct): self
    {
        return new self(CategoryProductData::fromModel($categoryProduct));
    }
}
