<?php

declare(strict_types=1);

namespace Shared\Domain\ValueObjects;

/** What another module needs to name a claim: its key and its heading. */
final readonly class ClaimHeading
{
    public function __construct(
        public int $id,
        public string $uuid,
        public string $reference,
        public string $claimantName,
        public string $address,
    ) {}
}
