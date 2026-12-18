<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Claims\Support\ClaimValidation;
use Shared\Domain\Enums\Permission;

final class StoreClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateClaim->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return app(ClaimValidation::class)->rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return app(ClaimValidation::class)->attributes($this->rules());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(app(ClaimValidation::class)->normalize($this->all()));
    }
}
