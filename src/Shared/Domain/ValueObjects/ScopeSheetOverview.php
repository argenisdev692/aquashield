<?php

declare(strict_types=1);

namespace Shared\Domain\ValueObjects;

/** What the claim screen shows of its scope sheet. The URLs are short-lived. */
final readonly class ScopeSheetOverview
{
    /** @param list<string> $damagePhotoUrls in the order of the areas */
    public function __construct(
        public ?string $frontPhotoUrl,
        public array $damagePhotoUrls,
        public ?string $registeredAt,
    ) {}
}
