<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Http\Controllers;

use Modules\LeadAppointment\Application\Dtos\LeadFilterData;
use Modules\LeadAppointment\Application\Dtos\LeadListItemData;
use Modules\LeadAppointment\Application\Dtos\NewLeadPreviewData;
use Modules\LeadAppointment\Application\Dtos\NewLeadSummaryData;
use Modules\LeadAppointment\Application\Ports\LeadReader;
use Modules\LeadAppointment\Domain\Enums\LeadStatus;

/**
 * The header bell. A lead is "new" while it sits in that pipeline stage, so it
 * leaves the count when someone moves it. It reads the same filtered list as the
 * leads table, without spam.
 */
final readonly class NewLeadSummaryController
{
    private const int PREVIEW_SIZE = 5;

    public function __construct(private LeadReader $leads) {}

    public function __invoke(): NewLeadSummaryData
    {
        $page = $this->leads->paginate(new LeadFilterData(
            pipelineStatus: LeadStatus::New->value,
            spam: 'ham',
            perPage: self::PREVIEW_SIZE,
        ));

        return new NewLeadSummaryData(
            count: $page->total(),
            latest: array_values(array_map(
                static fn (LeadListItemData $lead): NewLeadPreviewData => new NewLeadPreviewData(
                    uuid: $lead->uuid,
                    fullName: $lead->fullName,
                    createdAt: $lead->createdAt,
                ),
                $page->items(),
            )),
        );
    }
}
