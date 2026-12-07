<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Portfolios\Models\Portfolio;
use Shared\Domain\Enums\Permission;

final class ReorderPortfolioImagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdatePortfolio->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'order' => ['required', 'array', 'min:1', 'max:'.Portfolio::MAX_IMAGES],
            'order.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /** @return list<string> */
    public function order(): array
    {
        return array_values(array_map(strval(...), (array) $this->validated('order', [])));
    }
}
