<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Application\Services;

use Carbon\CarbonImmutable;
use Modules\LeadAppointment\Domain\Enums\Region;

/**
 * "Today" for a company-wide date: the zone of the default region, the same one
 * the availability pages show. A closure or a lead date is not tied to one
 * visit's region, so the browser's clock and the server's UTC day are both the
 * wrong answer near midnight.
 */
final readonly class CompanyCalendar
{
    public function today(): string
    {
        $region = Region::from((string) config('lead-appointment.default_region', Region::Houston->value));

        return CarbonImmutable::now($region->timezone())->toDateString();
    }
}
