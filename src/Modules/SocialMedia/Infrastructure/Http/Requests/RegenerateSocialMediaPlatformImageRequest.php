<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

final class RegenerateSocialMediaPlatformImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateSocialMedia->value) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'image_mode' => ['required', 'string', 'in:full,base'],
        ];
    }
}
