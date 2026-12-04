<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\MortgageCompanies\Support\MortgageCompanyValidation;
use Shared\Domain\Enums\Permission;

final class StoreMortgageCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateMortgageCompany->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return MortgageCompanyValidation::rules();
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            MortgageCompanyValidation::requireSource($validator, $this->input('verified_at'), $this->input('source_url'));
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(MortgageCompanyValidation::normalize($this->only(['mortgage_company_name', 'phone', 'email'])));
    }
}
