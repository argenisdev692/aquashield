<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\LeadAppointment\Domain\Exceptions\PastDateException;
use Modules\LeadAppointment\Http\Requests\Concerns\ResolvesCompanyToday;
use Shared\Domain\Enums\Permission;

final class BulkRangeExceptionRequest extends FormRequest
{
    use ResolvesCompanyToday;

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateAvailabilityException->value) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // `to >= from >= today`: one rule on `from` keeps the whole range out of the past.
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->companyToday()],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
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
        return ['from.after_or_equal' => PastDateException::TODAY_OR_LATER];
    }
}
