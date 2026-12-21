<?php

declare(strict_types=1);

namespace Modules\Estimates\Adapters;

use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Shared\Domain\Ports\EstimateDirectory;
use Shared\Domain\ValueObjects\ClaimEstimates;

/** `EstimateDirectory` for the claim screen. */
final readonly class EstimateDirectoryAdapter implements EstimateDirectory
{
    public function forClaim(int $claimId): ClaimEstimates
    {
        $rows = Estimate::query()
            ->where('claim_id', $claimId)
            ->orderByDesc('sequence')
            ->get(['uuid', 'status']);

        return new ClaimEstimates(
            count: $rows->count(),
            latestUuid: $rows->first()?->uuid,
            approved: $rows->contains(static fn (Estimate $row): bool => $row->status === EstimateStatus::Approved),
        );
    }
}
