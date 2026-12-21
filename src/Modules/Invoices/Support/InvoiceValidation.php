<?php

declare(strict_types=1);

namespace Modules\Invoices\Support;

use Closure;
use Modules\Invoices\Models\Invoice;

/**
 * The transport rules shared by create and update. What depends on stored rows
 * (the estimate, line totals, the amount paid) is checked where it is written.
 */
final class InvoiceValidation
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $percent = ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'];
        $date = ['sometimes', 'nullable', 'date_format:Y-m-d'];

        return [
            'invoice_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'bill_to_name' => ['sometimes', 'required', 'string', 'max:255'],
            // The property's street, unit, city, state and ZIP can add up to about 720 characters.
            'bill_to_address' => ['sometimes', 'required', 'string', 'max:1000'],
            'bill_to_phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'bill_to_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'date_received' => $date,
            'date_inspected' => $date,
            'date_entered' => $date,
            'price_list_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'overhead_percent' => $percent,
            'profit_percent' => $percent,
            'tax_percent' => $percent,
            'amount_paid' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999.99'],
            'items' => ['present', 'array', 'list', 'max:'.Invoice::MAX_ITEMS, self::printable(...)],
            'items.*' => ['array:service_date,service_name,description,unit,quantity,rate,taxable'],
            'items.*.service_date' => $date,
            'items.*.service_name' => ['required', 'string', 'max:255'],
            'items.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'items.*.unit' => ['required', 'string', 'max:20'],
            // Zero is a line that only informs, such as a price billed later if approved.
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000'],
            'items.*.rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000'],
            'items.*.taxable' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /** The printed invoice has to fit in a request: see `Estimate::MAX_DESCRIPTION_CHARS`. */
    private static function printable(string $attribute, mixed $value, Closure $fail): void
    {
        $characters = 0;

        foreach (is_array($value) ? $value : [] as $item) {
            $description = is_array($item) ? ($item['description'] ?? null) : null;
            $characters += is_string($description) ? mb_strlen($description) : 0;
        }

        if ($characters > Invoice::MAX_DESCRIPTION_CHARS) {
            $fail('The descriptions add up to over '.number_format(Invoice::MAX_DESCRIPTION_CHARS).' characters. Shorten some so the invoice can be printed.');
        }
    }
}
