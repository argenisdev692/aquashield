<?php

declare(strict_types=1);

namespace Modules\Zones\Support;

use Illuminate\Validation\Rule;
use Modules\Zones\Enums\ZoneType;
use Modules\Zones\Models\Zone;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class ZoneValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $input = CatalogInput::normalize($input, 'zone_name');

        // Stored upper case, so the exact-match unique index also holds without case.
        if (is_string($input['code'] ?? null)) {
            $input['code'] = mb_strtoupper(trim($input['code']));
        }

        return $input;
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the unique checks
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'zone_name' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(Zone::class, $uuid),
            ],
            'zone_type' => ['sometimes', 'required', Rule::enum(ZoneType::class)],
            // Deleted records keep their code, as they keep their name.
            'code' => [
                'sometimes',
                'nullable',
                'bail',
                'string',
                'max:20',
                'alpha_dash:ascii',
                Rule::unique(Zone::class, 'code')->ignore($uuid, 'uuid'),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
