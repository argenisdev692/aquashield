<?php

declare(strict_types=1);

namespace Modules\Estimates\Data;

use Modules\Estimates\Models\EstimateItem;
use Modules\Estimates\Support\Hundredths;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class EstimateItemData extends Data
{
    public function __construct(
        public string $uuid,
        public ?string $productUuid,
        public ?string $section,
        public string $name,
        public ?string $description,
        public string $unit,
        public string $quantity,
        public string $unitPrice,
        public string $amount,
        public string $depreciation,
        public bool $taxable,
    ) {}

    /** @param EstimateItem $item with `product` */
    public static function fromModel(EstimateItem $item): self
    {
        return new self(
            uuid: $item->uuid,
            productUuid: $item->product?->uuid,
            section: $item->section,
            name: $item->name,
            description: $item->description,
            unit: $item->unit,
            quantity: $item->quantity,
            unitPrice: Hundredths::toDecimal($item->unit_price_minor),
            amount: Hundredths::toDecimal($item->amount_minor),
            depreciation: Hundredths::toDecimal($item->depreciation_minor),
            taxable: $item->taxable,
        );
    }
}
