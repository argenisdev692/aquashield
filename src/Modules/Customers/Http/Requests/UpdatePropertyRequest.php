<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Customers\Support\PropertyValidation;
use Modules\Customers\Support\StaleEditRule;
use Shared\Domain\Enums\Permission;

/** Address fields only: who is linked changes through the ownership endpoints. */
final class UpdatePropertyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateProperty->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...PropertyValidation::rules(partial: true), ...StaleEditRule::rules()];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PropertyValidation::normalize($this->only(PropertyValidation::inputKeys())));
    }
}
