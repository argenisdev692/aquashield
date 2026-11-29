<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class BlogCategoryCollectionData extends Data
{
    /** @param list<BlogCategoryData> $data */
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
            data: BlogCategoryData::fromModels($paginator->items(), $storage),
            currentPage: $paginator->currentPage(),
            lastPage: $paginator->lastPage(),
            perPage: $paginator->perPage(),
            from: $paginator->firstItem(),
            to: $paginator->lastItem(),
            total: $paginator->total(),
        );
    }
}
