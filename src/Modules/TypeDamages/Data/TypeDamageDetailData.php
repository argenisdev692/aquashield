<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Data;

use Modules\TypeDamages\Models\TypeDamage;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `typeDamage` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TypeDamageDetailData extends Data
{
    public function __construct(public TypeDamageData $data) {}

    public static function fromModel(TypeDamage $typeDamage): self
    {
        return new self(TypeDamageData::fromModel($typeDamage));
    }
}
