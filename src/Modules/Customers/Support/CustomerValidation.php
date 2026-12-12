<?php

declare(strict_types=1);

namespace Modules\Customers\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Shared\Domain\Services\UsPhoneNormalizer;
use Shared\Support\CatalogInput;

/** The single write contract of a customer, shared by the web and the API. */
final class CustomerValidation
{
    /**
     * Applied before validation, so the uniqueness rule compares what would
     * actually be written: squished names, a lower-case e-mail, E.164 phones.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        foreach (['first_name', 'last_name', 'occupation'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $input[$key] = Str::squish($input[$key]);
            }
        }

        if (is_string($input['email'] ?? null)) {
            $input['email'] = mb_strtolower(trim($input['email']));
        }

        foreach (['cell_phone', 'home_phone'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $input[$key] = UsPhoneNormalizer::normalize($input[$key]);
            }
        }

        return $input;
    }

    /** @return list<string> every key `normalize()` reads */
    public static function inputKeys(): array
    {
        return ['first_name', 'last_name', 'email', 'cell_phone', 'home_phone', 'occupation'];
    }

    /**
     * @param string|null $ignoreUuid the customer being updated
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $partial = false, ?string $ignoreUuid = null): array
    {
        $required = [...($partial ? ['sometimes'] : []), 'bail', 'required'];

        return [
            'first_name' => [...$required, 'string', 'max:120'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'email' => [
                ...$required,
                'string',
                'email:rfc',
                'max:255',
                // A deleted customer no longer holds its e-mail (the partial index agrees).
                Rule::unique('customers', 'email')->whereNull('deleted_at')->ignore($ignoreUuid, 'uuid'),
            ],
            'cell_phone' => CatalogInput::phoneRules(),
            'home_phone' => CatalogInput::phoneRules(),
            'occupation' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
