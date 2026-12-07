<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Portfolios\Models\Portfolio;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class PortfolioCollectionData extends Data
{
    /** @param list<PortfolioData> $data */
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $perPage,
        public int $total,
    ) {}

    /** @param LengthAwarePaginator<int, Portfolio> $paginator */
    public static function fromPaginator(LengthAwarePaginator $paginator, StoragePort $storage): self
    {
        return new self(
            data: array_values(array_map(
                static fn (Portfolio $portfolio): PortfolioData => PortfolioData::fromModel($portfolio, $storage),
                $paginator->items(),
            )),
            currentPage: $paginator->currentPage(),
            perPage: $paginator->perPage(),
            total: $paginator->total(),
        );
    }
}
