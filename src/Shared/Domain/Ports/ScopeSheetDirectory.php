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
}
