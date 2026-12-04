<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Hidden anti-spam fields a public form must echo back on submission. The
 * encrypted timestamp proves the client fetched a challenge; the randomized
 * field name is the trap a naive bot fills in.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class HoneypotData extends Data
{
    public function __construct(
        public readonly bool $enabled,
        public readonly string $nameFieldName,
        public readonly string $unrandomizedNameFieldName,
        public readonly string $validFromFieldName,
        public readonly string $encryptedValidFrom,
        public readonly bool $withCsp,
    ) {}
}
