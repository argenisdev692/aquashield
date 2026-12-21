<?php

declare(strict_types=1);

namespace Modules\Estimates\Queries;

use App\Models\User;
use Modules\Claims\Models\Claim;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Ports\ScopeSheetDirectory;

/**
 * The claims an estimate may be opened on: the ones the person reaches whose
 * scope sheet is registered.
 */
final readonly class EstimateClaimOptionsQuery
{
    private const int LIMIT = 20;

    /** How many matches are checked for a registered sheet per round, newest first. */
    private const int PAGE = 200;

    /** Rounds at most, so a picker never walks the whole table: 25 × 200 = 5,000 claims. */
    private const int MAX_PAGES = 25;

    public function __construct(private ScopeSheetDirectory $scopeSheets, private int $pageSize = self::PAGE) {}

    /**
     * The newest claims that are ready. Matches are read a page at a time until
     * enough are ready, so claims with no registered sheet do not crowd out older
     * ones that have one.
     *
     * @return list<SelectOptionData>
     */
    public function search(User $actor, ?string $term): array
    {
        $ready = [];
        $before = null;

        for ($round = 0; $round < self::MAX_PAGES && count($ready) < self::LIMIT; $round++) {
            $page = Claim::query()->visibleTo($actor)->search($term);

            if ($before !== null) {
                $page->where('id', '<', $before);
            }

            $ids = $page
                ->orderByDesc('id')
                ->limit($this->pageSize)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($ids === []) {
                break;
            }

            $found = $this->scopeSheets->registeredAmong(array_values($ids));
            rsort($found);
            $ready = [...$ready, ...$found];
            $before = min($ids);

            if (count($ids) < $this->pageSize) {
                break;
            }
        }

        return $this->options(array_slice($ready, 0, self::LIMIT));
    }

    /** Null when the claim is not the actor's, or its scope sheet is not registered. */
    public function find(User $actor, string $uuid): ?SelectOptionData
    {
        $id = Claim::query()->visibleTo($actor)->where('uuid', $uuid)->value('id');

        if (! is_numeric($id)) {
            return null;
        }

        return $this->options($this->scopeSheets->registeredAmong([(int) $id]))[0] ?? null;
    }

    /**
     * @param list<int> $ids
     * @return list<SelectOptionData>
     */
    private function options(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return array_values(Claim::query()
            ->with(['customer:id,uuid,first_name,last_name,deleted_at', 'property:id,uuid,address,address_2,city,state,zip_code'])
            ->whereIn('id', $ids)
            ->latest('id')
            ->get()
            ->map(static fn (Claim $claim): SelectOptionData => new SelectOptionData(
                value: $claim->uuid,
                label: implode(' · ', array_filter([
                    $claim->claim_internal_id,
                    $claim->customer?->fullName(),
                    $claim->property->addressLine(),
                ])),
            ))
            ->all());
    }
}
