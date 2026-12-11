<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

/** Only the name changes; what a payee is and links to is fixed. */
final class UpdateTaxPayeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateTaxDocument->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['display_name' => ['required', 'string', 'max:255']];
    }
}
