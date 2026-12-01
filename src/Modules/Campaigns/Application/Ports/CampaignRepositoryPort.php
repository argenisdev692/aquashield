<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use Modules\Campaigns\Data\CampaignFilterData;
use Modules\Campaigns\Domain\Models\CampaignRecord;

/**
 * Read/write contract for campaigns, expressed in domain terms.
 *
 * Returns {@see CampaignRecord}, never an Eloquent model: an interface that
 * leaks the ORM moved nothing but its `use` statement, and it would make this
 * port unsubstitutable in a DB-free test (`SKILL-ARCHITECTURE` §5).
 */
interface CampaignRepositoryPort
{
    /**
     * @return LengthAwarePaginator<int, CampaignRecord>
     */
    public function paginate(CampaignFilterData $filters, int $perPage, ?int $ownerId = null): LengthAwarePaginator;

    public function findByUuid(string $uuid): ?CampaignRecord;

    /**
     * Campaigns whose `scheduled_at` has been reached (cron auto-publish).
     *
     * @return LazyCollection<int, CampaignRecord>
     */
    public function dueForScheduledPublishing(): LazyCollection;

    /**
     * The caller's most recent still-running generation for the same brief.
     * Idempotency guard: a double submit/refresh reuses the running campaign
     * instead of starting a second billed loop.
     */
    public function findInFlight(int $createdBy, string $briefHash, int $withinMinutes = 15): ?CampaignRecord;

    /**
     * Creates the row inside its own transaction.
     *
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): CampaignRecord;

    /**
     * Persists the attributes inside its own transaction and returns the
     * refreshed record. Callers address the row by its public identifier, so a
     * stale model can never be written back over a newer one.
     *
     * @param array<string, mixed> $attributes
     */
    public function update(string $uuid, array $attributes, ?int $expectedScriptVersion = null): CampaignRecord;

    public function softDelete(string $uuid): bool;

    public function restore(string $uuid): bool;

    /**
     * @param array<int, string> $uuids
     */
    public function bulkSoftDeleteByUuid(array $uuids, ?int $ownerId = null): int;

    /**
     * @param array<int, string> $uuids
     */
    public function bulkRestoreByUuid(array $uuids, ?int $ownerId = null): int;
}
