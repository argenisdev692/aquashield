<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\InsuranceCompanies\Support\InsuranceCompanyValidation;
use Shared\Domain\Enums\Permission;

final class StoreInsuranceCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateInsuranceCompany->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return InsuranceCompanyValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(InsuranceCompanyValidation::normalize($this->only(['insurance_company_name', 'phone', 'email'])));
    }
}
