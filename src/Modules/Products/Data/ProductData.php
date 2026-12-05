<?php

declare(strict_types=1);

namespace Modules\Products\Data;

use Modules\Products\Models\Product;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ProductData extends Data
{
    public function __construct(
        public string $uuid,
        public string $productName,
        public ?string $productDescription,
        public ?string $price,
        public ?string $unit,
        public ?string $orderPosition,
        public string $categoryUuid,
        public string $categoryName,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** Needs `category` loaded: see `ProductBuilder::withCategory()`. */
    public static function fromModel(Product $product): self
    {
        return new self(
            uuid: $product->uuid,
            productName: $product->product_name,
            productDescription: $product->product_description,
            price: $product->price,
            unit: $product->unit,
            orderPosition: $product->order_position,
            categoryUuid: $product->category->uuid,
            categoryName: $product->category->category_product_name,
            createdAt: $product->created_at?->toIso8601String(),
            updatedAt: $product->updated_at?->toIso8601String(),
            deletedAt: $product->deleted_at?->toIso8601String(),
        );
    }
}
