<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

use Shared\Domain\ValueObjects\ScopeSheetOverview;

/** The scope sheet of a claim, seen from another module. */
interface ScopeSheetDirectory
{
    /**
     * Null when the claim has none. The caller has already checked that the
     * person reaches the claim and may view scope sheets.
     */
    public function overview(int $claimId): ?ScopeSheetOverview;

    /** How many times the claim's sheet has been saved; null when it has none. */
    public function revision(int $claimId): ?int;

    /**
     * Which of these claims have a registered sheet: its PDF was written. That
     * is what "the scope sheet is complete" means to other modules.
     *
     * @param list<int> $claimIds
     * @return list<int>
     */
    public function registeredAmong(array $claimIds): array;
}
