<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Modules\MortgageCompanies\Support\MortgageCompanyValidation;
use Shared\Domain\Enums\Permission;

final class UpdateMortgageCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateMortgageCompany->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return MortgageCompanyValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    /**
     * Judged on the record as it would be saved: a partial update must not strip
     * the source from a verified contact.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $current = MortgageCompany::query()
                ->where('uuid', $this->route('uuid'))
                ->first(['source_url', 'verified_at']);

            if ($current === null) {
                return;
            }

            MortgageCompanyValidation::requireSource(
                $validator,
                $this->exists('verified_at') ? $this->input('verified_at') : $current->verified_at,
                $this->exists('source_url') ? $this->input('source_url') : $current->source_url,
            );
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(MortgageCompanyValidation::normalize($this->only(['mortgage_company_name', 'phone', 'email'])));
    }
}
