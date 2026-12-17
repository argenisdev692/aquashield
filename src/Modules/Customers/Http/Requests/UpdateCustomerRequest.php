<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Customers\Support\CustomerValidation;
use Modules\Customers\Support\StaleEditRule;
use Shared\Domain\Enums\Permission;

final class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateCustomer->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return [
            ...CustomerValidation::rules(partial: true, ignoreUuid: is_string($uuid) ? $uuid : null),
            ...StaleEditRule::rules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerValidation::normalize($this->only(CustomerValidation::inputKeys())));
    }
}
