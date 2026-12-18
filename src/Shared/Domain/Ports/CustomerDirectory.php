<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

use Shared\Domain\ValueObjects\ContactCard;

/** Customers, seen from another module. Writes go through the owner's own action. */
interface CustomerDirectory
{
    /** @return array<string, array<int, mixed>> the write contract of a new customer */
    public function inputRules(): array;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> the values as they would be stored
     */
    public function normalizeInput(array $input): array;

    /**
     * @param bool $withContact search and show contact data; without it names only
     * @return array<string, string> active customers, uuid => label
     */
    public function options(?string $search, bool $withContact, int $limit = 20): array;

    /** An active customer, share-locked when called inside a transaction. */
    public function find(string $uuid): ?ContactCard;

    /** @param array<string, mixed> $attributes validated with `inputRules()` */
    public function create(array $attributes, ?int $actorId): ContactCard;
}
