<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Shared\Application\DTOs\SoftDeleteFilterData;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class PostFilterData extends SoftDeleteFilterData
{
    /** @var list<string> */
    public const array SORTABLE = ['created_at', 'post_title', 'post_status', 'published_at', 'seo_score'];

    public function __construct(
        ?string $search = null,
        ?string $status = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        public ?string $categoryUuid = null,
        public bool $trashed = false,
        public string $sortField = 'created_at',
        public int $sortOrder = -1,
    ) {
        parent::__construct($search, $status, $dateFrom, $dateTo);
    }

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            ...self::baseRules(),
            'status' => ['nullable', 'string', 'in:draft,published,scheduled'],
            'category_uuid' => ['nullable', 'uuid'],
            'trashed' => ['sometimes', 'boolean'],
            'sort_field' => ['sometimes', 'required', 'string', 'in:'.implode(',', self::SORTABLE)],
            'sort_order' => ['sometimes', 'required', 'integer', 'in:1,-1'],
        ];
    }

    public function resolvedSortField(): string
    {
        return in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'created_at';
    }

    public function resolvedSortDirection(): string
    {
        return $this->sortOrder === 1 ? 'asc' : 'desc';
    }
}
