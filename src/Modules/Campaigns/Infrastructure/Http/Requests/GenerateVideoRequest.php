<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class GenerateVideoRequest extends FormRequest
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
            'confirm' => ['required', 'accepted'],
            'expected_hash' => ['required', 'string', 'size:64'],
        ];
    }
}
