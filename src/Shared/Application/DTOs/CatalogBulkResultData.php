<?php

declare(strict_types=1);

namespace Shared\Application\DTOs;

use Spatie\LaravelData\Data;

final class CatalogBulkResultData extends Data
{
    public function __construct(public int $affected) {}
}
