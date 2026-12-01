<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReorderScenesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'uuids' => ['required', 'array', 'min:1', 'max:100'],
            'uuids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
