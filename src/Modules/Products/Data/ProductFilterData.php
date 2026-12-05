<?php

declare(strict_types=1);

namespace Modules\Products\Data;

use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;

/** The catalogue list contract plus a category filter. */
final class ProductFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $category = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['product_name', 'price', 'unit', 'category', 'created_at', 'updated_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [...parent::rules(), 'category' => ['nullable', 'uuid']];
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    protected static function tableInput(array $query): array
    {
        $filter = $query['filter'] ?? [];
        $nested = is_array($filter) ? $filter : [];

        return [
            ...parent::tableInput($query),
            'category' => $nested['category'] ?? $query['category'] ?? null,
        ];
    }
}
