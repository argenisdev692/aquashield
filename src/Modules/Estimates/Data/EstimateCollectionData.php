<?php

declare(strict_types=1);

namespace Modules\Estimates\Data;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Estimates\Models\Estimate;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class EstimateCollectionData extends Data
{
    /** @param list<EstimateData> $data */
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $perPage,
        public int $total,
    ) {}

    /** @param LengthAwarePaginator<int, Estimate> $paginator */
    public static function fromPaginator(LengthAwarePaginator $paginator): self
    {
        return new self(
            data: array_values(array_map(EstimateData::fromModel(...), $paginator->items())),
            currentPage: $paginator->currentPage(),
            perPage: $paginator->perPage(),
            total: $paginator->total(),
        );
    }
}
