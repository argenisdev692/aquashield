<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class PostCollectionData extends Data
{
    /**
     * @param list<PostListData> $data
     */
    public function __construct(
        public array $data,
        public PostPageMetaData $meta,
    ) {}
}
