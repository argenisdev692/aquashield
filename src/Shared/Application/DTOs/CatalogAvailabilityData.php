<?php

declare(strict_types=1);

namespace Shared\Application\DTOs;

use Spatie\LaravelData\Data;

/**
 * Answer of the while-typing check. A value that is not available only stops the
 * save when `blocking` is true; otherwise it is a warning.
 */
final class CatalogAvailabilityData extends Data
{
    public function __construct(
        public bool $available,
        public bool $blocking,
        public string $message,
    ) {}
}
