<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Support;

use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class ServiceCategoryValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return CatalogInput::normalize($input, 'category');
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'category' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(ServiceCategory::class, $uuid),
            ],
            'type' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
