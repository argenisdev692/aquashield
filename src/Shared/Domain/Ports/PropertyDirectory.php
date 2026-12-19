<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

/** Properties and who is on them, seen from another module. */
interface PropertyDirectory
{
    /** @return array<string, array<int, mixed>> the write contract of a new property */
    public function inputRules(): array;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> the values as they would be stored
     */
    public function normalizeInput(array $input): array;

    /** @return array<string, string> active properties, uuid => address */
    public function options(?string $search, int $limit = 20): array;

    /**
     * Roles a person may be added with from outside the property screens. The
     * owner place is not one of them: handing it over is an ownership change.
     *
     * @return array<string, string> value => label
     */
    public function joinableRoles(): array;

    /**
     * @param array<string, mixed> $attributes validated with `inputRules()`
     * @param list<array{customer_uuid: string, role: string}> $signers the others on it, in `joinableRoles()`
     * @return int the internal key of the new property
     */
    public function createOwnedBy(array $attributes, string $ownerUuid, ?int $actorId, array $signers = []): int;

    /** Whether this user registered the property. Its owner is a customer, not a user. */
    public function wasRegisteredBy(string $propertyUuid, int $userId): bool;

    /**
     * Lock an active property and make sure the customer is on it, adding them
     * with `$role` when they are not. Call inside a transaction.
     *
     * @param string|null $customerUuid null only checks the property
     * @param bool $mayAdd false refuses a customer who is not on it yet, under the `customer` key
     * @return int the internal key of the property
     */
    public function attach(string $propertyUuid, ?string $customerUuid, ?string $role, bool $mayAdd): int;
}
