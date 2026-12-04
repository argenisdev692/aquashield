<?php

declare(strict_types=1);

namespace Modules\AllianceCompanies\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\AllianceCompanies\Support\AllianceCompanyValidation;
use Shared\Domain\Enums\Permission;

final class UpdateAllianceCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateAllianceCompany->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return AllianceCompanyValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(AllianceCompanyValidation::normalize($this->only(['alliance_company_name', 'phone', 'email'])));
    }
}
