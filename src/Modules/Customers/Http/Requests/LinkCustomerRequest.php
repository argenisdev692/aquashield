<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Customers\Support\PropertyValidation;
use Shared\Domain\Enums\Permission;

/** The role a customer holds on a property; changing who is on it is updating the property. */
final class LinkCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateProperty->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return PropertyValidation::roleRules();
    }
}
