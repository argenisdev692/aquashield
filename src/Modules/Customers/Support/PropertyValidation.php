<?php

declare(strict_types=1);

namespace Modules\Customers\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Customers\Enums\PropertyRole;

/** The single write contract of a property, shared by the web and the API. */
final class PropertyValidation
{
    /** The most people one property can be created with; more are linked one by one. */
    public const int MAX_CUSTOMERS_ON_CREATE = 10;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        foreach (['address', 'address_2', 'city', 'state', 'postal_code'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $input[$key] = Str::squish($input[$key]);
            }
        }

        if (is_string($input['country'] ?? null)) {
            $input['country'] = strtoupper(trim($input['country']));
        }

        return $input;
    }

    /** @return list<string> every key `normalize()` reads */
    public static function inputKeys(): array
    {
        return ['address', 'address_2', 'city', 'state', 'postal_code', 'country', 'latitude', 'longitude'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(bool $partial = false): array
    {
        $required = [...($partial ? ['sometimes'] : []), 'bail', 'required'];

        return [
            'address' => [...$required, 'string', 'max:255'],
            'address_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'state' => ['sometimes', 'nullable', 'string', 'max:60'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9 -]*$/'],
            'country' => ['sometimes', 'string', 'size:2', 'alpha:ascii'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'decimal:0,7', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'decimal:0,7', 'between:-180,180'],
        ];
    }

    /**
     * The people a new property starts with. "At least one owner" is a business
     * rule, so `SavePropertyAction` checks it; this only guards the shape.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function customersRules(): array
    {
        return [
            'customers' => ['required', 'array', 'min:1', 'max:'.self::MAX_CUSTOMERS_ON_CREATE],
            'customers.*.customer_uuid' => [
                'bail',
                'required',
                'uuid',
                'distinct',
                Rule::exists('customers', 'uuid')->whereNull('deleted_at'),
            ],
            'customers.*.role' => ['required', Rule::enum(PropertyRole::class)],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function roleRules(): array
    {
        return ['role' => ['required', Rule::enum(PropertyRole::class)]];
    }
}
