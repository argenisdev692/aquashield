<?php

declare(strict_types=1);

namespace Modules\Products\Data;

use Modules\Products\Models\Product;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `product` prop of the show and edit screens, and the API detail body. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ProductDetailData extends Data
{
    public function __construct(public ProductData $data) {}

    public static function fromModel(Product $product): self
    {
        return new self(ProductData::fromModel($product));
    }
}
