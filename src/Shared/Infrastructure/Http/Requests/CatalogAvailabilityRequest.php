<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input of the debounced availability probe every catalogue shares.
 *
 * The capability check is the route's `permission:CREATE_X|UPDATE_X`, which
 * differs per catalogue; this request only requires a signed-in user.
 */
final class CatalogAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            // `name` is the catalogue's name column; the client never names a column.
            'field' => ['required', 'string', 'in:name,phone'],
            'value' => ['required', 'string', 'max:255'],
            // The record being edited, so its own value reads as available.
            'ignore_uuid' => ['nullable', 'uuid'],
        ];
    }
}
