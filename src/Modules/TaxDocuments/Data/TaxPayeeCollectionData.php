<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Data;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\TaxDocuments\Models\TaxPayee;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One page of the payee list, as the screen reads it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TaxPayeeCollectionData extends Data
{
    /** @param list<TaxPayeeData> $data */
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $perPage,
        public int $total,
    ) {}

    /** @param LengthAwarePaginator<int, TaxPayee> $paginator rows with `currentForm` loaded */
    public static function fromPaginator(LengthAwarePaginator $paginator): self
    {
        return new self(
            data: array_values(array_map(TaxPayeeData::fromModel(...), $paginator->items())),
            currentPage: $paginator->currentPage(),
            perPage: $paginator->perPage(),
            total: $paginator->total(),
        );
    }
}
