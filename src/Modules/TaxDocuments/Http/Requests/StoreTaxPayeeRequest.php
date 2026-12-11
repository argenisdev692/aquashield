<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\TaxDocuments\Enums\PayeeKind;
use Shared\Domain\Enums\Permission;

/** Authorization is the route's permission middleware. */
final class StoreTaxPayeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateTaxDocument->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(PayeeKind::class)],
            'display_name' => ['required_unless:kind,company', 'nullable', 'string', 'max:255'],
            'user_uuid' => ['nullable', 'prohibited_unless:kind,individual', 'uuid', Rule::exists('users', 'uuid')->whereNull('deleted_at')],
        ];
    }
}
