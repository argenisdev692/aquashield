<?php

declare(strict_types=1);

namespace Modules\Claims\Data;

use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;

/**
 * The claim list contract, shared by the web list, the API list and the export.
 * `created_from` / `created_to` are calendar days in `timezone` (UTC when none).
 */
final class ClaimFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '-created_at',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $claimStatus = null,
        public ?string $typeDamage = null,
        public ?string $insuranceCompany = null,
        public ?string $dateOfLossFrom = null,
        public ?string $dateOfLossTo = null,
        public ?string $createdFrom = null,
        public ?string $createdTo = null,
        public ?string $timezone = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['created_at', 'updated_at', 'date_of_loss', 'claim_internal_id'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...parent::rules(),
            'claim_status' => ['nullable', 'uuid'],
            'type_damage' => ['nullable', 'uuid'],
            'insurance_company' => ['nullable', 'uuid'],
            'date_of_loss_from' => ['nullable', 'date_format:Y-m-d'],
            'date_of_loss_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_of_loss_from'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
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
        $input = parent::tableInput($query);
        // Newest claims first.
        $input['sort'] = $query['sort'] ?? '-created_at';

        foreach ([
            'claim_status', 'type_damage', 'insurance_company', 'date_of_loss_from',
            'date_of_loss_to', 'created_from', 'created_to', 'timezone',
        ] as $key) {
            $input[$key] = $nested[$key] ?? $query[$key] ?? null;
        }

        return $input;
    }
}
