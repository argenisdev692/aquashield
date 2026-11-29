<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class PublicBlogCategoryFilterData extends Data
{
    public function __construct(
        public int $page = 1,
        public int $perPage = 15,
    ) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PER_PAGE],
        ];
    }
}
