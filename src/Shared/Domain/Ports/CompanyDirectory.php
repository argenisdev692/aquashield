<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

/**
 * What another module may do with a company catalogue: list it, point at a
 * record, or register one that is not listed yet. Each catalogue has its own
 * sub-interface so a consumer says which one it needs.
 */
interface CompanyDirectory
{
    /**
     * The fields accepted when registering a company inline, keyed by field name,
     * without the uniqueness rule: an existing name is reused, not refused.
     *
     * @return array<string, array<int, mixed>>
     */
    public function inputRules(): array;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> the values as they would be stored
     */
    public function normalizeInput(array $input): array;

    /** @return array<string, string> active companies matching the term, uuid => name */
    public function options(?string $search, int $limit = 20): array;

    /** The internal key of an active record, null when there is none. */
    public function idFor(string $uuid): ?int;

    /**
     * Reuse the company with this name (ignoring case) or create it. A name held
     * by a deleted record is refused: restoring it is an administrator's call.
     *
     * @param array<string, mixed> $attributes validated with `inputRules()`
     * @return int the internal key
     */
    public function findOrCreate(array $attributes, ?int $actorId): int;
}
