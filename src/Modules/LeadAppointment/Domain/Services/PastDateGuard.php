<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Domain\Services;

use Modules\LeadAppointment\Domain\Exceptions\PastDateException;

/**
 * Dates an operator sets must not point at a day that is over, but only when
 * the operator changes them. A lead saved with a stale follow-up date, or a
 * closure that already happened, must still accept its other edits, so a value
 * equal to the stored one is never re-judged.
 *
 * Pure: `$today` is a `Y-m-d` string the caller resolves in the company zone,
 * and `Y-m-d` strings compare correctly as strings.
 */
final readonly class PastDateGuard
{
    /**
     * An inspection that is over is a record, not a plan. Public because the
     * create request judges a new lead's dates by the same statuses.
     */
    public const array CLOSED_INSPECTION = ['completed', 'declined'];

    public function assertFollowUp(?string $new, ?string $stored, string $today): void
    {
        if ($this->movedToThePast($new, $stored, $today)) {
            throw PastDateException::followUp();
        }
    }

    /**
     * @param string|null $status the inspection status the lead will have after the write
     */
    public function assertInspection(?string $new, ?string $stored, ?string $status, string $today): void
    {
        if (in_array($status, self::CLOSED_INSPECTION, true)) {
            return;
        }

        if ($this->movedToThePast($new, $stored, $today)) {
            throw PastDateException::inspection();
        }
    }

    public function assertClosureDay(string $new, ?string $stored, string $today): void
    {
        if ($this->movedToThePast($new, $stored, $today)) {
            throw PastDateException::closure();
        }
    }

    private function movedToThePast(?string $new, ?string $stored, string $today): bool
    {
        return $new !== null && $new !== '' && $new !== $stored && $new < $today;
    }
}
