<?php

declare(strict_types=1);

namespace Shared\Domain\ValueObjects;

/** What the claim screen shows of its invoices. */
final readonly class ClaimInvoices
{
    public function __construct(
        public int $count,
        public ?string $latestUuid,
        /** One of them was sent or paid. */
        public bool $issued,
    ) {}
}
