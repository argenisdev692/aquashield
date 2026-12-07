<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Http\Requests\Concerns;

use Modules\LeadAppointment\Application\Services\CompanyCalendar;

/**
 * The company's "today" for a rule such as `after_or_equal:`. The zone knowledge
 * lives in `CompanyCalendar`; a request only asks for the date.
 */
trait ResolvesCompanyToday
{
    protected function companyToday(): string
    {
        return resolve(CompanyCalendar::class)->today();
    }
}
