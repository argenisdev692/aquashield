<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Modules\ScopeSheets\Models\ScopeSheet;
use Shared\Domain\Enums\Permission;

final class AddScopeSheetPhotosRequest extends FormRequest
{
    private const int MAX_PHOTO_KB = 10240;

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateScopeSheet->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:'.ScopeSheet::MAX_UPLOAD_BATCH],
            'photos.*' => [
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:'.self::MAX_PHOTO_KB,
                'dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096',
            ],
        ];
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        $files = $this->validated('photos');

        return is_array($files)
            ? array_values(array_filter($files, static fn (mixed $file): bool => $file instanceof UploadedFile))
            : [];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photos.*.dimensions' => 'Each photo must be between 32 and 4096 pixels on each side.',
            'photos.*.max' => 'Each photo must be 10 MB or smaller.',
        ];
    }
}
