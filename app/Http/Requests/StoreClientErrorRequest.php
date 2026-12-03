<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Browser-written text bound for the log, so every field is short and typed.
 * Guests are allowed: the sign-in screen can fail too.
 */
final class StoreClientErrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(['render', 'script', 'promise', 'network', 'http', 'asset'])],
            'message' => ['required', 'string', 'max:500'],
            'path' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'integer', 'between:0,599'],
            'request_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._-]{1,64}$/'],
        ];
    }
}
