<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ContactSupportReceiptData extends Data
{
    public function __construct(
        public readonly string $reference,
        public readonly string $status = 'received',
    ) {}
}
