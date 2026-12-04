<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Data;

use Modules\TypeDamages\Models\TypeDamage;
use Shared\Domain\Enums\Severity;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class TypeDamageData extends Data
{
    public function __construct(
        public string $uuid,
        public string $typeDamageName,
        public ?string $description,
        public Severity $severity,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(TypeDamage $typeDamage): self
    {
        return new self(
            uuid: $typeDamage->uuid,
            typeDamageName: $typeDamage->type_damage_name,
            description: $typeDamage->description,
            severity: $typeDamage->severity,
            createdAt: $typeDamage->created_at?->toIso8601String(),
            updatedAt: $typeDamage->updated_at?->toIso8601String(),
            deletedAt: $typeDamage->deleted_at?->toIso8601String(),
        );
    }
}
