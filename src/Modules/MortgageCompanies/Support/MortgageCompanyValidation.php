<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Support;

use Illuminate\Validation\Validator;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class MortgageCompanyValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return CatalogInput::normalize($input, 'mortgage_company_name');
    }

    /**
     * A contact counts as verified only against a source: `verified_at` without
     * `source_url` would claim a check nobody can repeat.
     */
    public static function requireSource(Validator $validator, mixed $verifiedAt, mixed $sourceUrl): void
    {
        if ($verifiedAt !== null && $sourceUrl === null) {
            $validator->errors()->add('verified_at', 'Add the source URL before marking the contact as verified.');
        }
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'mortgage_company_name' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(MortgageCompany::class, $uuid),
            ],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'phone' => CatalogInput::phoneRules(),
            'email' => CatalogInput::emailRules(),
            'website' => CatalogInput::urlRules(255),
            'source_url' => CatalogInput::urlRules(500),
            'verified_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
