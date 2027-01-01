<?php

declare(strict_types=1);

namespace Modules\Customers\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Shared\Application\Rules\PersonName;
use Shared\Domain\Services\UsPhoneNormalizer;
use Shared\Support\CatalogInput;

/** The single write contract of a customer, shared by the web and the API. */
final class CustomerValidation
{
    /**
     * Applied before validation, so the uniqueness rule compares what would
     * actually be written: capitalized names and occupation, a lower-case
     * e-mail, E.164 phones.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        foreach (['first_name', 'last_name'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $input[$key] = PersonName::normalize($input[$key]);
            }
        }

        if (is_string($input['occupation'] ?? null)) {
            $input['occupation'] = self::capitalizeWords(Str::squish($input['occupation']));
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

    /**
     * Upper-cases the first letter of each word and leaves the rest as typed, so
     * an acronym such as "HVAC" survives. Client mirror: `capitalizeWords` in
     * `resources/js/lib/names.ts`.
     */
    public static function capitalizeWords(string $value): string
    {
        return (string) preg_replace_callback(
            '/(^|[\s\-\/(])(\p{Ll})/u',
            static fn (array $match): string => $match[1].mb_strtoupper($match[2]),
            $value,
        );
    }

    /** @return list<string> every key `normalize()` reads */
    public static function inputKeys(): array
    {
        return ['first_name', 'last_name', 'email', 'cell_phone', 'home_phone', 'occupation'];
    }

    /**
     * A first name, a last name and an e-mail are required. A partial update may
     * leave them out and keep the stored ones, but never blank them. The
     * `last_name` column stays nullable: a row saved before the rule is read as it
     * is, and asked for a last name on its next edit. A new customer also needs a
     * cell phone; an update may leave it blank.
     *
     * @param string|null $ignoreUuid the customer being updated
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $partial = false, ?string $ignoreUuid = null): array
    {
        $required = [...($partial ? ['sometimes'] : []), 'bail', 'required'];
        $phone = CatalogInput::phoneRules();

        return [
            'first_name' => [...$required, 'string', 'max:'.PersonName::MAX_LENGTH, new PersonName],
            'last_name' => [...$required, 'string', 'max:'.PersonName::MAX_LENGTH, new PersonName],
            'email' => [
                ...$required,
                'string',
                'email:rfc',
                'max:255',
                // A deleted customer no longer holds its e-mail (the partial index agrees).
                Rule::unique('customers', 'email')->whereNull('deleted_at')->ignore($ignoreUuid, 'uuid'),
            ],
            'cell_phone' => $partial ? $phone : ['bail', 'required', ...array_values(array_diff($phone, ['sometimes', 'nullable']))],
            'home_phone' => CatalogInput::phoneRules(),
            'occupation' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
