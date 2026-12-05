<?php

declare(strict_types=1);

namespace Modules\Zones\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Zones\Support\ZoneValidation;
use Shared\Domain\Enums\Permission;

final class UpdateZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateZone->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return ZoneValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ZoneValidation::normalize($this->only(['zone_name', 'code'])));
    }
}
