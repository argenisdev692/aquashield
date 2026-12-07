<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Application\Actions;

use Modules\LeadAppointment\Application\Dtos\AvailabilityExceptionData;
use Modules\LeadAppointment\Application\Dtos\SaveAvailabilityExceptionData;
use Modules\LeadAppointment\Application\Ports\AvailabilityReader;
use Modules\LeadAppointment\Application\Ports\AvailabilityWriter;
use Modules\LeadAppointment\Application\Services\CompanyCalendar;
use Modules\LeadAppointment\Domain\Services\PastDateGuard;

/**
 * Changing an existing closure. The request validates a new row's date against
 * today; only here is the stored date known, so moving a closure to a day that
 * is over is refused while editing its reason or window on that day is not.
 */
final readonly class UpdateAvailabilityExceptionAction
{
    public function __construct(
        private AvailabilityReader $availability,
        private AvailabilityWriter $availabilityWriter,
        private CompanyCalendar $calendar,
        private PastDateGuard $dates,
    ) {}

    public function execute(string $uuid, SaveAvailabilityExceptionData $data): AvailabilityExceptionData
    {
        $this->dates->assertClosureDay(
            $data->date,
            $this->availability->findException($uuid)?->date,
            $this->calendar->today(),
        );

        return $this->availabilityWriter->saveException($data, $uuid);
    }
}
