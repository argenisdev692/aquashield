<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\InsuranceCompanies\Support\InsuranceCompanyValidation;
use Shared\Domain\Enums\Permission;

final class UpdateInsuranceCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateInsuranceCompany->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return InsuranceCompanyValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(InsuranceCompanyValidation::normalize($this->only(['insurance_company_name', 'phone', 'email'])));
    }
}
