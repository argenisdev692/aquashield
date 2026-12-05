<?php

declare(strict_types=1);

namespace Modules\EmailData\Support;

use Modules\EmailData\Models\EmailData;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class EmailDataValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return CatalogInput::normalize($input, 'email');
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'email' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                'email:rfc',
                new UniqueCatalogName(EmailData::class, $uuid),
            ],
            'phone' => CatalogInput::phoneRules(),
            'type' => ['sometimes', 'nullable', 'string', 'max:50'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
