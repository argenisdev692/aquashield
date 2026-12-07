<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Modules\Portfolios\Support\PortfolioValidation;
use Shared\Domain\Enums\Permission;

final class AddPortfolioImagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdatePortfolio->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return PortfolioValidation::imageRules(required: true);
    }

    /** @return list<UploadedFile> */
    public function uploadedImages(): array
    {
        $files = $this->validated('images', []);

        return is_array($files)
            ? array_values(array_filter($files, static fn (mixed $file): bool => $file instanceof UploadedFile))
            : [];
    }
}
