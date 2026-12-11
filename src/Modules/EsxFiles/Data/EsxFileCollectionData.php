<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Data;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\EsxFiles\Models\EsxFile;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class EsxFileCollectionData extends Data
{
    /** @param list<EsxFileData> $data */
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $perPage,
        public int $total,
    ) {}

    public static function fromPaginator(LengthAwarePaginator $paginator, User $actor): self
    {
        return new self(
            data: array_values(array_map(
                static fn (EsxFile $file): EsxFileData => EsxFileData::fromModel($file, $actor),
                $paginator->items(),
            )),
            currentPage: $paginator->currentPage(),
            perPage: $paginator->perPage(),
            total: $paginator->total(),
        );
    }
}
