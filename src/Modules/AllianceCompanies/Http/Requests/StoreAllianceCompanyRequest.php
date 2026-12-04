<?php

declare(strict_types=1);

namespace Modules\AllianceCompanies\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\AllianceCompanies\Support\AllianceCompanyValidation;
use Shared\Domain\Enums\Permission;

final class StoreAllianceCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateAllianceCompany->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return AllianceCompanyValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(AllianceCompanyValidation::normalize($this->only(['alliance_company_name', 'phone', 'email'])));
    }
}
