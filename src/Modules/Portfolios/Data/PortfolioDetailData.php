<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\PortfolioImage;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `portfolio` prop of the show and edit screens, and the API detail body. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PortfolioDetailData extends Data
{
    /** @param list<PortfolioImageData> $images the whole gallery, in order */
    public function __construct(
        public PortfolioData $data,
        public array $images,
    ) {}

    /** Needs the relations of `PortfolioBuilder::withDetailRelations()`. */
    public static function fromModel(Portfolio $portfolio, StoragePort $storage): self
    {
        return new self(
            PortfolioData::fromModel($portfolio, $storage),
            array_values($portfolio->images
                ->map(static fn (PortfolioImage $image): PortfolioImageData => PortfolioImageData::fromModel($image, $storage))
                ->all()),
        );
    }
}
