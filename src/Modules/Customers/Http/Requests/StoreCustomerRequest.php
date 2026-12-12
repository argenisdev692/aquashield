<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Customers\Support\CustomerValidation;
use Shared\Domain\Enums\Permission;

final class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateCustomer->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CustomerValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerValidation::normalize($this->only(CustomerValidation::inputKeys())));
    }
}
