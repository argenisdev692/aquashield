<?php

declare(strict_types=1);

namespace Modules\Estimates\Support;

use Closure;
use Illuminate\Validation\Rule;
use Modules\Estimates\Enums\EstimateType;
use Modules\Estimates\Models\Estimate;

/**
 * The transport rules shared by create and update. What depends on stored rows
 * (parent, products, line totals) is checked where it is written.
 */
final class EstimateValidation
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $percent = ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'];
        $money = ['numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'];

        return [
            'type' => ['sometimes', 'required', Rule::enum(EstimateType::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'overhead_percent' => $percent,
            'profit_percent' => $percent,
            'tax_percent' => $percent,
            'deductible' => ['sometimes', 'required', ...$money],
            'items' => ['present', 'array', 'list', 'max:'.Estimate::MAX_ITEMS, self::printable(...)],
            'items.*' => ['array:product_uuid,section,name,description,unit,quantity,unit_price,depreciation,taxable'],
            'items.*.product_uuid' => ['sometimes', 'nullable', 'uuid'],
            'items.*.section' => ['sometimes', 'nullable', 'string', 'max:100'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'items.*.unit' => ['required', 'string', 'max:20'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000'],
            'items.*.depreciation' => ['sometimes', 'required', ...$money],
            'items.*.taxable' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /** The printed estimate has to fit in a request: see `Estimate::MAX_DESCRIPTION_CHARS`. */
    private static function printable(string $attribute, mixed $value, Closure $fail): void
    {
        $characters = 0;

        foreach (is_array($value) ? $value : [] as $item) {
            $description = is_array($item) ? ($item['description'] ?? null) : null;
            $characters += is_string($description) ? mb_strlen($description) : 0;
        }

        if ($characters > Estimate::MAX_DESCRIPTION_CHARS) {
            $fail('The descriptions add up to over '.number_format(Estimate::MAX_DESCRIPTION_CHARS).' characters. Shorten some so the estimate can be printed.');
        }
    }
}
