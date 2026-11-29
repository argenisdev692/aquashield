<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Modules\Blog\Models\BlogCategory;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class BlogCategoryDetailData extends Data
{
    public function __construct(public BlogCategoryData $data) {}

    public static function fromModel(BlogCategory $category, StoragePort $storage): self
    {
        return new self(BlogCategoryData::fromModel($category, $storage));
    }
}
