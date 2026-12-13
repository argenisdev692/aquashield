<?php

declare(strict_types=1);

namespace Modules\Customers\Data;

use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;

/** The property list contract, shared by the web list, the API list and the export. */
final class PropertyFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $state = null,
        public ?string $country = null,
        public ?string $customer = null,
        public ?string $createdFrom = null,
        public ?string $createdTo = null,
        public ?string $timezone = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['address', 'city', 'state', 'zip_code', 'created_at', 'updated_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...parent::rules(),
            'state' => ['nullable', 'string', 'max:60'],
            'country' => ['nullable', 'string', 'size:2'],
            'customer' => ['nullable', 'uuid'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
            // `all_with_bc`: a browser may still report a renamed zone such as Asia/Calcutta.
            'timezone' => ['nullable', 'timezone:all_with_bc'],
        ];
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
            'state' => $nested['state'] ?? $query['state'] ?? null,
            'country' => $nested['country'] ?? $query['country'] ?? null,
            'customer' => $nested['customer'] ?? $query['customer'] ?? null,
            'created_from' => $nested['created_from'] ?? $query['created_from'] ?? null,
            'created_to' => $nested['created_to'] ?? $query['created_to'] ?? null,
            'timezone' => $nested['timezone'] ?? $query['timezone'] ?? null,
        ];
    }
}
