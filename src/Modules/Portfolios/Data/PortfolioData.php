<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Modules\Portfolios\Models\Portfolio;
use Shared\Domain\Ports\StoragePort;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The list row: the first image and the image count, not the gallery. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PortfolioData extends Data
{
    public function __construct(
        public string $uuid,
        public string $title,
        public ?string $description,
        public string $status,
        public ?string $projectTypeUuid,
        public ?string $projectTypeTitle,
        public ?string $coverUrl,
        public int $imagesCount,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** Needs the relations of `PortfolioBuilder::withListRelations()` or `withDetailRelations()`. */
    public static function fromModel(Portfolio $portfolio, StoragePort $storage): self
    {
        $author = $portfolio->relationLoaded('user') ? $portfolio->user : null;
        // The detail screens load the whole gallery, the list only the cover.
        $cover = $portfolio->relationLoaded('images')
            ? $portfolio->images->first()
            : $portfolio->coverImage;

        return new self(
            uuid: $portfolio->uuid,
            title: $portfolio->title,
            description: $portfolio->description,
            status: $portfolio->status->value,
            projectTypeUuid: $portfolio->projectType?->uuid,
            projectTypeTitle: $portfolio->projectType?->title,
            coverUrl: $cover === null ? null : $storage->publicUrl($cover->path),
            imagesCount: (int) $portfolio->images_count,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $portfolio->created_at?->toIso8601String(),
            updatedAt: $portfolio->updated_at?->toIso8601String(),
            deletedAt: $portfolio->deleted_at?->toIso8601String(),
        );
    }
}
