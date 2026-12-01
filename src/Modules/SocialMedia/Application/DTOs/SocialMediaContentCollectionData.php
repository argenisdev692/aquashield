<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Response envelope for the staff social media list.
 *
 * `meta` is explicit because a raw Laravel paginator serializes
 * `current_page`, `last_page` and `total` at the top level, while the React
 * page (and the generated TypeScript contract) reads `content.meta.*`.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaContentCollectionData extends Data
{
    /**
     * @param list<SocialMediaContentListItemData> $data
     */
    public function __construct(
        public array $data,
        public SocialMediaPageMetaData $meta,
    ) {}

    /**
     * @param LengthAwarePaginator<int, SocialMediaContentListItemData> $paginator
     */
    public static function fromPaginator(LengthAwarePaginator $paginator): self
    {
        return new self(
            data: array_values($paginator->items()),
            meta: new SocialMediaPageMetaData(
                currentPage: $paginator->currentPage(),
                perPage: $paginator->perPage(),
                total: $paginator->total(),
                lastPage: $paginator->lastPage(),
            ),
        );
    }
}
