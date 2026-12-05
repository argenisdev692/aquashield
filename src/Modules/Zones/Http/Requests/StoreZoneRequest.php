<?php

declare(strict_types=1);

namespace Modules\Zones\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Zones\Support\ZoneValidation;
use Shared\Domain\Enums\Permission;

final class StoreZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateZone->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ZoneValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ZoneValidation::normalize($this->only(['zone_name', 'code'])));
    }
}
