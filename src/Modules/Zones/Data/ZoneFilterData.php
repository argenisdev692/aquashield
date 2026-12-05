<?php

declare(strict_types=1);

namespace Modules\Zones\Data;

use Illuminate\Validation\Rule;
use Modules\Zones\Enums\ZoneType;
use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;

/** The catalogue list contract plus a type filter. */
final class ZoneFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?ZoneType $zoneType = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['zone_name', 'zone_type', 'code', 'created_at', 'updated_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [...parent::rules(), 'zone_type' => ['nullable', Rule::enum(ZoneType::class)]];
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
            'zone_type' => $nested['zone_type'] ?? $query['zone_type'] ?? null,
        ];
    }
}
