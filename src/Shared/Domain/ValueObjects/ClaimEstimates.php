<?php

declare(strict_types=1);

namespace Shared\Domain\ValueObjects;

/** What the claim screen shows of its estimates. */
final readonly class ClaimEstimates
{
    public function __construct(
        public int $count,
        public ?string $latestUuid,
        public bool $approved,
    ) {}
}
