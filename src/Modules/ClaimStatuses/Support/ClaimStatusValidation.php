<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Support;

use Modules\ClaimStatuses\Models\ClaimStatus;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class ClaimStatusValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $input = CatalogInput::normalize($input, 'claim_status_name');

        // One stored form, the same one the seeder writes.
        if (is_string($input['background_color'] ?? null)) {
            $input['background_color'] = strtoupper($input['background_color']);
        }

        return $input;
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'claim_status_name' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(ClaimStatus::class, $uuid),
            ],
            // `size:7` narrows `hex_color` to #RRGGBB: one form, and it fits the column.
            'background_color' => ['sometimes', 'nullable', 'bail', 'string', 'size:7', 'hex_color'],
        ];
    }
}
