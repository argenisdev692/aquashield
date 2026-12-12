<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Customers\Support\PropertyValidation;
use Shared\Domain\Enums\Permission;

final class StorePropertyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateProperty->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...PropertyValidation::rules(), ...PropertyValidation::customersRules()];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PropertyValidation::normalize($this->only(PropertyValidation::inputKeys())));
    }
}
