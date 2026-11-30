<?php

declare(strict_types=1);

namespace Modules\Post\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Post\Http\Requests\Concerns\ValidatesPostAiProvider;
use Shared\Domain\Enums\Permission;

final class SuggestPostTopicsRequest extends FormRequest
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
            'category_uuid' => [
                'required',
                'uuid',
                Rule::exists('blog_categories', 'uuid')
                    ->where('status', 'active')
                    ->whereNull('deleted_at'),
            ],
            'topic' => ['nullable', 'string', 'max:255'],
            'provider' => $this->postAiProviderRules(mustDifferFromEvaluator: false),
        ];
    }
}
