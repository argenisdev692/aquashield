<?php

declare(strict_types=1);

namespace Modules\PublicCompanies\Support;

use Modules\PublicCompanies\Models\PublicCompany;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class PublicCompanyValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return CatalogInput::normalize($input, 'public_company_name');
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'public_company_name' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(PublicCompany::class, $uuid),
            ],
            'unit' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'phone' => CatalogInput::phoneRules(),
            'email' => CatalogInput::emailRules(),
            'website' => CatalogInput::urlRules(255),
        ];
    }
}
