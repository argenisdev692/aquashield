<?php

declare(strict_types=1);

namespace Modules\Post\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Post\Domain\Enums\PostImageMode;
use Modules\Post\Http\Requests\Concerns\ValidatesPostAiProvider;
use Shared\Domain\Enums\Permission;

final class GeneratePostContentRequest extends FormRequest
{
    use ValidatesPostAiProvider;

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreatePost->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'max:255'],
            'angle' => ['nullable', 'string', 'max:500'],
            'key_trend' => ['nullable', 'string', 'max:255'],
            'image_mode' => ['nullable', Rule::enum(PostImageMode::class)],
            'provider' => $this->postAiProviderRules(mustDifferFromEvaluator: true),
        ];
    }
}
