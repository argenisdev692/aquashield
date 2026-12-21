<?php

declare(strict_types=1);

namespace Modules\Invoices\Data;

use Modules\Estimates\Support\Hundredths;
use Modules\Invoices\Models\InvoiceItem;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class InvoiceItemData extends Data
{
    public function __construct(
        public string $uuid,
        public ?string $serviceDate,
        public string $serviceName,
        public ?string $description,
        public string $unit,
        public string $quantity,
        public string $rate,
        public string $amount,
        public bool $taxable,
    ) {}

    public static function fromModel(InvoiceItem $item): self
    {
        return new self(
            uuid: $item->uuid,
            serviceDate: $item->service_date?->toDateString(),
            serviceName: $item->service_name,
            description: $item->description,
            unit: $item->unit,
            quantity: $item->quantity,
            rate: Hundredths::toDecimal($item->rate_minor),
            amount: Hundredths::toDecimal($item->amount_minor),
            taxable: $item->taxable,
        );
    }
}
