<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Data;

use Modules\ServiceCategories\Models\ServiceCategory;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ServiceCategoryData extends Data
{
    public function __construct(
        public string $uuid,
        public string $category,
        public ?string $type,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(ServiceCategory $serviceCategory): self
    {
        $author = $serviceCategory->relationLoaded('user') ? $serviceCategory->user : null;

        return new self(
            uuid: $serviceCategory->uuid,
            category: $serviceCategory->category,
            type: $serviceCategory->type,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $serviceCategory->created_at?->toIso8601String(),
            updatedAt: $serviceCategory->updated_at?->toIso8601String(),
            deletedAt: $serviceCategory->deleted_at?->toIso8601String(),
        );
    }
}
