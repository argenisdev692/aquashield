<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Data;

use Spatie\LaravelData\Data;

final class ScopeSheetPhotoData extends Data
{
    public function __construct(
        public string $uuid,
        public string $url,
    ) {}
}
