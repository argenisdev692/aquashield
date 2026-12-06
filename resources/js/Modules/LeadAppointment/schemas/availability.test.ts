import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    availabilityExceptionSchema,
    availabilityRulePayload,
    availabilityRuleSchema,
    bulkClosureSchema,
    wireWindow,
    type AvailabilityExceptionFormValues,
} from './availability';

const openDay: AvailabilityExceptionFormValues = {
    date: '2026-12-24',
    is_available: true,
    start_time: '08:00',
    end_time: '12:00',
    reason: 'Christmas Eve',
};

/** Fixed "now" (Jan 1 2026, 06:00 in Chicago) so "today" never drifts under the fixtures. */
beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-01-01T12:00:00Z'));
});

afterEach(() => {
    vi.useRealTimers();
});

const exceptionSchema = availabilityExceptionSchema({ timezone: 'America/Chicago' });
const closureSchema = bulkClosureSchema('America/Chicago');

describe('availabilityExceptionSchema', () => {
    it('refuses a new closure on a past day, and accepts today', () => {
        const past = exceptionSchema.safeParse({ ...openDay, date: '2025-12-31' });

        expect(past.success).toBe(false);

        if (!past.success) {
            expect(past.error.issues[0]).toMatchObject({
                path: ['date'],
                message: 'Choose today or a later date',
            });
        }

        expect(exceptionSchema.safeParse({ ...openDay, date: '2026-01-01' }).success).toBe(true);
    });

    it('lets an existing closure keep its past date, but not move to another one', () => {
        const editing = availabilityExceptionSchema({
            timezone: 'America/Chicago',
            unchanged: '2025-11-20',
        });

        expect(editing.safeParse({ ...openDay, date: '2025-11-20' }).success).toBe(true);
        expect(editing.safeParse({ ...openDay, date: '2025-11-21' }).success).toBe(false);
    });

    it('accepts an open day with a valid window', () => {
        expect(exceptionSchema.safeParse(openDay).success).toBe(true);
    });

    it('accepts a closed day without a window', () => {
        expect(
            exceptionSchema.safeParse({
                ...openDay,
                is_available: false,
                start_time: '',
                end_time: '',
            }).success,
        ).toBe(true);
    });

    it('rejects an end at or before the start', () => {
        const result = exceptionSchema.safeParse({ ...openDay, end_time: '08:00' });

        expect(result.success).toBe(false);

        if (!result.success) {
            expect(result.error.issues[0]?.path).toEqual(['end_time']);
        }
    });

    it('rejects a 24-hour clock that is not HH:MM', () => {
        const result = exceptionSchema.safeParse({ ...openDay, start_time: '8:00' });

        expect(result.success).toBe(false);

        if (!result.success) {
            expect(result.error.issues[0]?.path).toEqual(['start_time']);
        }
    });

    it('rejects a malformed date and an over-long reason', () => {
        expect(exceptionSchema.safeParse({ ...openDay, date: '24/12/2026' }).success).toBe(false);
        expect(exceptionSchema.safeParse({ ...openDay, reason: 'x'.repeat(256) }).success).toBe(
            false,
        );
    });
});

describe('bulkClosureSchema', () => {
    it('refuses a range that starts in the past', () => {
        const result = closureSchema.safeParse({
            from: '2025-12-31',
            to: '2026-01-03',
            reason: '',
        });

        expect(result.success).toBe(false);

        if (!result.success) {
            expect(result.error.issues[0]?.path).toEqual(['from']);
        }
    });

    it('rejects a range that ends before it starts', () => {
        const result = closureSchema.safeParse({
            from: '2026-05-10',
            to: '2026-05-09',
            reason: '',
        });

        expect(result.success).toBe(false);

        if (!result.success) {
            expect(result.error.issues[0]?.path).toEqual(['to']);
        }
    });

    it('accepts a single-day range', () => {
        expect(
            closureSchema.safeParse({ from: '2026-05-10', to: '2026-05-10', reason: '' }).success,
        ).toBe(true);
    });
});

describe('availabilityRuleSchema', () => {
    it('rejects an inverted weekly window', () => {
        const result = availabilityRuleSchema.safeParse({
            day_of_week: '1',
            start_time: '17:00',
            end_time: '09:00',
            is_available: true,
        });

        expect(result.success).toBe(false);
    });

    it('rejects a weekday outside the 0-6 range', () => {
        expect(
            availabilityRuleSchema.safeParse({
                day_of_week: '7',
                start_time: '08:00',
                end_time: '17:00',
                is_available: true,
            }).success,
        ).toBe(false);
    });

    it('preserves a closed rule when building the wire payload', () => {
        expect(
            availabilityRulePayload({
                day_of_week: '1',
                start_time: '08:00',
                end_time: '17:00',
                is_available: false,
            }),
        ).toEqual({
            day_of_week: 1,
            start_time: '08:00',
            end_time: '17:00',
            is_available: false,
        });
    });
});

describe('wireWindow', () => {
    it('keeps the window for an open day', () => {
        expect(wireWindow(openDay)).toEqual({ start_time: '08:00', end_time: '12:00' });
    });

    it('sends null times for a closed day', () => {
        expect(wireWindow({ ...openDay, is_available: false })).toEqual({
            start_time: null,
            end_time: null,
        });
    });

    it('sends null times when the window never became valid', () => {
        expect(wireWindow({ ...openDay, start_time: '' })).toEqual({
            start_time: null,
            end_time: null,
        });
    });
});
