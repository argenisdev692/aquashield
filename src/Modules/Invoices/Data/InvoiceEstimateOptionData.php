<?php

declare(strict_types=1);

namespace Modules\Invoices\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One approved estimate the new invoice may bill. */
#[MapOutputName(SnakeCaseMapper::class)]
final class InvoiceEstimateOptionData extends Data
{
    public function __construct(
        public string $uuid,
        public string $number,
        public string $type,
        public string $total,
    ) {}
}
