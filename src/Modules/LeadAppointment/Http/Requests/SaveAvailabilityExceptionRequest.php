<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\LeadAppointment\Application\Ports\AvailabilityReader;
use Modules\LeadAppointment\Http\Rules\NotInThePast;
use Shared\Domain\Enums\Permission;

final class SaveAvailabilityExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(
            $this->isMethod('POST') ? Permission::CreateAvailabilityException->value : Permission::UpdateAvailabilityException->value,
        ) ?? false;
    }

    /**
     * A new day may not be in the past; an existing row keeps its own date, so
     * editing the reason of an old closure still works.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(AvailabilityReader $availability): array
    {
        $uuid = $this->route('uuid');
        $current = is_string($uuid) ? $availability->findException($uuid)?->date : null;

        return [
            'date' => ['required', 'date_format:Y-m-d', NotInThePast::forRegion(null, $current)],
            'is_available' => ['sometimes', 'boolean'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_if:is_available,true'],
            'end_time' => ['nullable', 'date_format:H:i', 'required_if:is_available,true', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
