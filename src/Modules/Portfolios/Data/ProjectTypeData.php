<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Modules\Portfolios\Models\ProjectType;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ProjectTypeData extends Data
{
    public function __construct(
        public string $uuid,
        public string $title,
        public ?string $description,
        public string $serviceCategoryUuid,
        public string $serviceCategoryName,
        public ?string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** Needs `serviceCategory` and `user` loaded: see `ProjectTypeBuilder::withListRelations()`. */
    public static function fromModel(ProjectType $type): self
    {
        $author = $type->relationLoaded('user') ? $type->user : null;

        return new self(
            uuid: $type->uuid,
            title: $type->title,
            description: $type->description,
            serviceCategoryUuid: $type->serviceCategory->uuid,
            serviceCategoryName: $type->serviceCategory->category,
            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name),
            createdAt: $type->created_at?->toIso8601String(),
            updatedAt: $type->updated_at?->toIso8601String(),
            deletedAt: $type->deleted_at?->toIso8601String(),
        );
    }
}
