<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class PostPublicCollectionData extends Data
{
    /**
     * @param list<PostPublicData> $data
     */
    public function __construct(
        public array $data,
        public PostPageMetaData $meta,
    ) {}
}
