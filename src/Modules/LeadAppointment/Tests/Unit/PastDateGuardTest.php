<?php

declare(strict_types=1);

use Modules\LeadAppointment\Domain\Exceptions\PastDateException;
use Modules\LeadAppointment\Domain\Services\PastDateGuard;

const PAST_DATE_GUARD_TODAY = '2026-12-10';

it('accepts a follow-up date of today or later and an absent one', function (): void {
    $guard = new PastDateGuard;

    $guard->assertFollowUp('2026-12-10', null, PAST_DATE_GUARD_TODAY);
    $guard->assertFollowUp('2026-12-31', null, PAST_DATE_GUARD_TODAY);
    $guard->assertFollowUp(null, '2026-11-01', PAST_DATE_GUARD_TODAY);
    $guard->assertFollowUp('', null, PAST_DATE_GUARD_TODAY);

    expect(true)->toBeTrue();
});

it('refuses a follow-up date that moved to a day that is over', function (): void {
    try {
        (new PastDateGuard)->assertFollowUp('2026-12-09', '2026-12-20', PAST_DATE_GUARD_TODAY);
    } catch (PastDateException $exception) {
        expect($exception->field)->toBe('follow_up_date')
            ->and($exception->getMessage())->toBe(PastDateException::TODAY_OR_LATER);

        return;
    }

    $this->fail('A follow-up date in the past was accepted.');
});

it('does not re-judge a stored date the operator left alone', function (): void {
    $guard = new PastDateGuard;

    $guard->assertFollowUp('2026-11-20', '2026-11-20', PAST_DATE_GUARD_TODAY);
    $guard->assertInspection('2026-11-20', '2026-11-20', 'pending', PAST_DATE_GUARD_TODAY);
    $guard->assertClosureDay('2026-11-26', '2026-11-26', PAST_DATE_GUARD_TODAY);

    expect(true)->toBeTrue();
});

it('lets a completed or declined inspection point at the past', function (string $status): void {
    (new PastDateGuard)->assertInspection('2026-12-01', null, $status, PAST_DATE_GUARD_TODAY);

    expect(true)->toBeTrue();
})->with(['completed', 'declined']);

it('refuses a past inspection date while it is still a plan', function (?string $status): void {
    expect(fn () => (new PastDateGuard)->assertInspection('2026-12-01', null, $status, PAST_DATE_GUARD_TODAY))
        ->toThrow(PastDateException::class, PastDateException::INSPECTION);
})->with([null, 'pending', 'confirmed']);

it('refuses moving a closure to a day that is over', function (): void {
    expect(fn () => (new PastDateGuard)->assertClosureDay('2026-12-09', '2026-12-20', PAST_DATE_GUARD_TODAY))
        ->toThrow(PastDateException::class);
});
