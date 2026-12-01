<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Pagination metadata for the staff social media list.
 *
 * The Inertia page consumes `content.meta.*`; a raw Laravel paginator
 * serializes those values at the top level, so the controller maps it through
 * {@see SocialMediaContentCollectionData} instead of exposing the transport
 * shape directly.
 */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaPageMetaData extends Data
{
    public function __construct(
        public int $currentPage,
        public int $perPage,
        public int $total,
        public int $lastPage,
    ) {}
}
