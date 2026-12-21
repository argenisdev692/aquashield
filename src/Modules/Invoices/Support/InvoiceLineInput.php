<?php

declare(strict_types=1);

namespace Modules\Invoices\Support;

/** One line as a request or an estimate gives it. Quantity and rate are two-decimal figures as text. */
final readonly class InvoiceLineInput
{
    public function __construct(
        public ?string $serviceDate,
        public string $serviceName,
        public ?string $description,
        public string $unit,
        public string $quantity,
        public string $rate,
        public bool $taxable,
    ) {}
}
