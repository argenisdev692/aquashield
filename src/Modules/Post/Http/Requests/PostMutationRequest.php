<?php

declare(strict_types=1);

namespace Modules\Post\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class PostMutationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'content' => ['required', 'string', 'max:100000'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'category_uuid' => [
                'required',
                'uuid',
                Rule::exists('blog_categories', 'uuid')
                    ->where('status', 'active')
                    ->whereNull('deleted_at'),
            ],
            'status' => ['required', 'string', Rule::in(['draft', 'published', 'scheduled'])],
            'scheduled_at' => ['nullable', 'date', 'after:now', 'required_if:status,scheduled'],
            'cover_image' => [
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:4096',
                'dimensions:max_width=4096,max_height=4096',
            ],
            'cover_image_path' => ['nullable', 'string', 'max:255'],
            'remove_cover' => ['sometimes', 'boolean'],
            'generation_uuid' => [
                'nullable',
                'uuid',
                Rule::exists('post_ai_generations', 'uuid')
                    ->where('created_by', $this->user()?->id)
                    ->where('status', 'completed'),
            ],
        ];
    }
}
