<?php

declare(strict_types=1);

namespace Modules\Products\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Products\Models\CategoryProduct;

/** One definition of the write contract shared by create and update. */
final class ProductValidation
{
    /** The largest value decimal(10,2) can hold. */
    private const string MAX_PRICE = '99999999.99';

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        if (is_string($input['product_name'] ?? null)) {
            $input['product_name'] = Str::squish($input['product_name']);
        }

        return $input;
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(bool $partial = false): array
    {
        $required = [...($partial ? ['sometimes'] : []), 'bail', 'required'];

        return [
            'category_uuid' => [...$required, 'uuid', Rule::exists(CategoryProduct::class, 'uuid')->withoutTrashed()],
            'product_name' => [...$required, 'string', 'max:255'],
            'product_description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'price' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_PRICE],
            'unit' => ['sometimes', 'nullable', 'string', 'max:50'],
            'order_position' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
