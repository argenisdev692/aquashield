<?php

declare(strict_types=1);

namespace Modules\Blog\Data;

use Illuminate\Validation\Rule;
use Modules\Blog\Models\BlogCategory;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class BlogCategoryFilterData extends Data
{
    /** @var list<string> */
    private const array SORTS = [
        'blog_category_name',
        '-blog_category_name',
        'blog_category_slug',
        '-blog_category_slug',
        'status',
        '-status',
        'created_at',
        '-created_at',
        'updated_at',
        '-updated_at',
    ];

    public function __construct(
        public ?string $search = null,
        public ?string $status = null,
        public bool $trashed = false,
        public string $sort = '-created_at',
        public int $page = 1,
        public int $perPage = 15,
    ) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => [
                'nullable',
                'string',
                Rule::in([BlogCategory::STATUS_ACTIVE, BlogCategory::STATUS_SUSPENDED]),
            ],
            'trashed' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'required', 'string', Rule::in(self::SORTS)],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PER_PAGE],
        ];
    }
}
