<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\TaxDocuments\Enums\LlcClassification;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\TinType;
use Shared\Domain\Enums\Permission;
use Shared\Domain\Ports\HtmlPdfPort;

/**
 * The fields of a draft. All are optional until signing. The number and its type
 * travel together; leaving both out keeps the stored one. Authorization is on
 * the route and, for an existing draft, in the policy.
 *
 * An absent key leaves the stored value; a null one clears it.
 *
 * @phpstan-type W9DraftAttributes array{
 *     name?: string|null,
 *     business_name?: string|null,
 *     tax_classification?: string|null,
 *     llc_classification?: 'C'|'S'|'P'|null,
 *     other_classification?: string|null,
 *     has_foreign_partners?: bool|int|string,
 *     exempt_payee_code?: string|null,
 *     fatca_code?: string|null,
 *     address?: string|null,
 *     address_2?: string|null,
 *     city?: string|null,
 *     state?: string|null,
 *     zip_code?: string|null,
 *     requester_name_address?: string|null,
 *     account_numbers?: string|null,
 *     tin_type?: string|null,
 *     tin?: string|null,
 *     backup_withholding?: bool|int|string,
 * }
 */
final class W9DraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->isMethod('post') ? Permission::CreateTaxDocument : Permission::UpdateTaxDocument;

        return $this->user()?->can($permission->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        // The renderer draws a picture for a value shaped like one. That is for the signature alone.
        $text = static fn (int $max): array => ['sometimes', 'nullable', 'string', "max:{$max}", 'not_regex:'.HtmlPdfPort::IMAGE_VALUE];

        return [
            'name' => $text(255),
            'business_name' => $text(255),
            'tax_classification' => ['sometimes', 'nullable', Rule::enum(TaxClassification::class)],
            'llc_classification' => ['sometimes', 'nullable', Rule::enum(LlcClassification::class)],
            'other_classification' => $text(255),
            'has_foreign_partners' => ['sometimes', 'boolean'],
            'exempt_payee_code' => $text(10),
            'fatca_code' => $text(10),
            'address' => $text(255),
            'address_2' => $text(255),
            'city' => $text(255),
            'state' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha:ascii'],
            'zip_code' => ['sometimes', 'nullable', 'string', 'regex:/^\d{5}(-\d{4})?$/D'],
            'requester_name_address' => $text(500),
            'account_numbers' => $text(255),
            'tin_type' => ['present_with:tin', 'required_with:tin', 'nullable', Rule::enum(TinType::class)],
            'tin' => ['present_with:tin_type', 'required_with:tin_type', 'nullable', 'string', 'regex:/^\d{9}$/D'],
            'backup_withholding' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tin.regex' => 'The taxpayer number has nine digits.',
            '*.not_regex' => 'The :attribute must be text, not a picture.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $tin = $this->input('tin');

        if (is_string($tin)) {
            // Written as 000-00-0000 or 00-0000000, stored as digits.
            $this->merge(['tin' => str_replace(['-', ' '], '', $tin)]);
        }
    }
}
