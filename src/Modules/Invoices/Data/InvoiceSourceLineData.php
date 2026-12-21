<?php

declare(strict_types=1);

namespace Modules\Invoices\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An estimate line, as the new invoice form copies it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class InvoiceSourceLineData extends Data
{
    public function __construct(
        public string $serviceName,
        public ?string $description,
        public string $unit,
        public string $quantity,
        public string $rate,
        public bool $taxable,
    ) {}
}
