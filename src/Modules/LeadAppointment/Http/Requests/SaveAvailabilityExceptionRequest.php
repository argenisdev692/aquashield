<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\LeadAppointment\Domain\Exceptions\PastDateException;
use Modules\LeadAppointment\Http\Requests\Concerns\ResolvesCompanyToday;
use Shared\Domain\Enums\Permission;

final class SaveAvailabilityExceptionRequest extends FormRequest
{
    use ResolvesCompanyToday;

    public function authorize(): bool
    {
        return $this->user()?->can(
            $this->isMethod('POST') ? Permission::CreateAvailabilityException->value : Permission::UpdateAvailabilityException->value,
        ) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // A new closure must start today or later. An update keeps whatever date
        // the row already has, so a past row's reason stays editable; this request
        // cannot see the stored date, which only the repository knows.
        $dateRules = $this->isMethod('POST')
            ? ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->companyToday()]
            : ['required', 'date_format:Y-m-d'];

        return [
            'date' => $dateRules,
            'is_available' => ['sometimes', 'boolean'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_if:is_available,true'],
            'end_time' => ['nullable', 'date_format:H:i', 'required_if:is_available,true', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['date.after_or_equal' => PastDateException::TODAY_OR_LATER];
    }
}
