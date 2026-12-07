<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Modules\Portfolios\Support\PortfolioValidation;
use Shared\Domain\Enums\Permission;

final class StorePortfolioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreatePortfolio->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...PortfolioValidation::rules(), ...PortfolioValidation::imageRules()];
    }

    /**
     * The portfolio columns, without the uploads.
     *
     * @return array<string, mixed>
     */
    public function portfolioInput(): array
    {
        return array_diff_key($this->validated(), ['images' => true]);
    }

    /** @return list<UploadedFile> */
    public function uploadedImages(): array
    {
        $files = $this->validated('images', []);

        return is_array($files)
            ? array_values(array_filter($files, static fn (mixed $file): bool => $file instanceof UploadedFile))
            : [];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PortfolioValidation::normalize($this->only(['title'])));
    }
}
