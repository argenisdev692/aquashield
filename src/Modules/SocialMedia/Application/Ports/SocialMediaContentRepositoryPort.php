<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Ports;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentFilterData;
use Modules\SocialMedia\Application\ReadModels\SocialMediaContentPublicReadModel;
use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;

interface SocialMediaContentRepositoryPort
{
    /**
     * The admin list intentionally stays a paginator of records; mapping to a
     * response allowlist is the controller's job.
     */
    public function paginate(SocialMediaContentFilterData $filters, int $perPage): LengthAwarePaginator;

    public function findByUuid(string $uuid): ?SocialMediaContentRecord;

    /**
     * Anonymous landing-page feed: `published`, non-deleted packages only.
     * Kept separate from {@see self::paginate()} because the trust boundary and
     * the column allowlist genuinely diverge — this one is reachable by
     * unauthenticated internet traffic.
     *
     * @return LengthAwarePaginator<int, SocialMediaContentPublicReadModel>
     */
    public function paginatePublic(int $perPage): LengthAwarePaginator;

    /**
     * One `published` package by UUID, for the public detail view. Null for a
     * draft/scheduled/suspended package — an unauthenticated caller must not
     * be able to distinguish "not published yet" from "does not exist".
     */
    public function findPublishedByUuid(string $uuid): ?SocialMediaContentPublicReadModel;

    /**
     * Scheduled content packages whose `scheduled_at` has been reached,
     * ordered by internal id for keyset batching (cron auto-publish).
     */
    public function dueForScheduledPublishingAfter(int $afterId, int $limit = 200): Collection;

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): SocialMediaContentRecord;

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(string $uuid, array $attributes): SocialMediaContentRecord;

    public function softDelete(string $uuid): bool;

    public function restore(string $uuid): bool;

    /**
     * @param array<int, string> $uuids
     */
    public function bulkSoftDeleteByUuid(array $uuids): int;

    /**
     * @param array<int, string> $uuids
     */
    public function bulkRestoreByUuid(array $uuids): int;
}
