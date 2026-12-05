<?php

declare(strict_types=1);

namespace Modules\Products\Data;

use Modules\Products\Models\CategoryProduct;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class CategoryProductData extends Data
{
    public function __construct(
        public string $uuid,
        public string $categoryProductName,

        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(CategoryProduct $categoryProduct): self
    {
        return new self(
            uuid: $categoryProduct->uuid,
            categoryProductName: $categoryProduct->category_product_name,

            createdAt: $categoryProduct->created_at?->toIso8601String(),
            updatedAt: $categoryProduct->updated_at?->toIso8601String(),
            deletedAt: $categoryProduct->deleted_at?->toIso8601String(),
        );
    }
}
