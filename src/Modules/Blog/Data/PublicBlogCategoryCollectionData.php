<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Blog\Models\BlogCategory;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class PublicBlogCategoryCollectionData extends Data
{
    /** @param list<PublicBlogCategoryData> $data */
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $lastPage,
        public int $perPage,
        public ?int $from,
        public ?int $to,
        public int $total,
    ) {}

    public static function fromPaginator(LengthAwarePaginator $paginator, StoragePort $storage): self
    {
        return new self(
            data: array_map(
                static fn (BlogCategory $category): PublicBlogCategoryData => PublicBlogCategoryData::fromModel($category, $storage),
                $paginator->items(),
            ),
            currentPage: $paginator->currentPage(),
            lastPage: $paginator->lastPage(),
            perPage: $paginator->perPage(),
            from: $paginator->firstItem(),
            to: $paginator->lastItem(),
            total: $paginator->total(),
        );
    }
}
