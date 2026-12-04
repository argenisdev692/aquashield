<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Application\Dtos;

use Spatie\LaravelData\Data;

/** Leads still in the `new` stage, as the header bell polls them. */
final class NewLeadSummaryData extends Data
{
    /** @param list<NewLeadPreviewData> $latest */
    public function __construct(
        public int $count,
        public array $latest,
    ) {}
}
