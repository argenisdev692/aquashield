<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Modules\Portfolios\Models\PortfolioImage;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One gallery image. The object key stays on the server: only the public URL leaves it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PortfolioImageData extends Data
{
    public function __construct(
        public string $uuid,
        public string $url,
        public int $position,
    ) {}

    public static function fromModel(PortfolioImage $image, StoragePort $storage): self
    {
        return new self($image->uuid, $storage->publicUrl($image->path), $image->position);
    }
}
