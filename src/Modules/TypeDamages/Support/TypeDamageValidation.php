<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Support;

use Illuminate\Validation\Rule;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Domain\Enums\Severity;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class TypeDamageValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return CatalogInput::normalize($input, 'type_damage_name');
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'type_damage_name' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(TypeDamage::class, $uuid),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'severity' => ['sometimes', 'required', Rule::enum(Severity::class)],
        ];
    }
}
