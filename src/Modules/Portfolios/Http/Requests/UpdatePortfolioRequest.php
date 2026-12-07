<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Portfolios\Support\PortfolioValidation;
use Shared\Domain\Enums\Permission;

/** Fields only: the gallery has its own routes, so an update stays plain JSON for API clients. */
final class UpdatePortfolioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdatePortfolio->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return PortfolioValidation::rules(partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PortfolioValidation::normalize($this->only(['title'])));
    }
}
