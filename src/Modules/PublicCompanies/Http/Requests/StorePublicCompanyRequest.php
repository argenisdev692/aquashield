<?php

declare(strict_types=1);

namespace Modules\PublicCompanies\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\PublicCompanies\Support\PublicCompanyValidation;
use Shared\Domain\Enums\Permission;

final class StorePublicCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreatePublicCompany->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return PublicCompanyValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PublicCompanyValidation::normalize($this->only(['public_company_name', 'phone', 'email'])));
    }
}
