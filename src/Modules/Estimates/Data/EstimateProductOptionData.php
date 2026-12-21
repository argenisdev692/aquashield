<?php

declare(strict_types=1);

namespace Modules\Estimates\Data;

use Modules\Products\Models\Product;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A price list entry, as a line of an estimate copies it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class EstimateProductOptionData extends Data
{
    public function __construct(
        public string $uuid,
        public string $name,
        public ?string $unit,
        public ?string $price,
        public ?string $description,
    ) {}

    public static function fromModel(Product $product): self
    {
        return new self(
            uuid: $product->uuid,
            name: $product->product_name,
            unit: $product->unit,
            price: $product->price,
            description: $product->product_description,
        );
    }
}
