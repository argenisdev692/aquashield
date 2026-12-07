<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The catalogue list contract plus a service category filter. */
#[MapInputName(SnakeCaseMapper::class)]
final class ProjectTypeFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $serviceCategory = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['title', 'service_category', 'created_at', 'updated_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [...parent::rules(), 'service_category' => ['nullable', 'uuid']];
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
            'service_category' => $nested['service_category'] ?? $query['service_category'] ?? null,
        ];
    }
}
