<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Application\Actions;

use Modules\LeadAppointment\Application\Dtos\LeadData;
use Modules\LeadAppointment\Application\Dtos\UpdateLeadData;
use Modules\LeadAppointment\Application\Ports\LeadReader;
use Modules\LeadAppointment\Application\Ports\LeadWriter;
use Modules\LeadAppointment\Application\Services\CompanyCalendar;
use Modules\LeadAppointment\Domain\Services\PastDateGuard;
use Modules\LeadAppointment\Domain\Services\RegionResolver;

/**
 * The update write path. Region is derived from the submitted address; a
 * phone-only lead keeps its stored region, and an unsupported address clears
 * it instead of leaving a contradictory value behind. A follow-up or inspection
 * date the operator changes must not point at a day that is over; one the lead
 * already holds is left alone.
 */
final readonly class UpdateLeadAction
{
    public function __construct(
        private LeadReader $leads,
        private LeadWriter $leadWriter,
        private RegionResolver $regions,
        private CompanyCalendar $calendar,
        private PastDateGuard $dates,
    ) {}

    public function execute(string $uuid, UpdateLeadData $data): LeadData
    {
        $current = $this->leads->find($uuid);
        $today = $this->calendar->today();

        $this->dates->assertFollowUp($data->followUpDate, $current?->followUpDate, $today);
        $this->dates->assertInspection(
            $data->inspectionDate,
            $current?->inspectionDate,
            $data->inspectionStatus?->value,
            $today,
        );

        $data->region = $this->regions
            ->resolve($data->state, $data->city, $data->zipCode, $data->region ?? $current?->region)
            ?->value;

        return $this->leadWriter->update($uuid, $data);
    }
}
