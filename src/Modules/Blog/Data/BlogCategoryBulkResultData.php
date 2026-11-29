<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class BlogCategoryBulkResultData extends Data
{
    public function __construct(public int $affected) {}
}
