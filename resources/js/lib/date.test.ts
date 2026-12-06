import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    formatUtcDateTime,
    formatWallClockDateTime,
    isPastDate,
    isPastWallClock,
    wallClockNow,
} from './date';

describe('wall clock helpers', () => {
    afterEach(() => {
        vi.useRealTimers();
    });

    it('reads the date and minute in the requested zone, not the UTC ones', () => {
        // 05:30 UTC on Dec 7 is still the evening of Dec 6 in Chicago (UTC-6).
        const now = new Date('2026-12-07T05:30:00Z');

        expect(wallClockNow('America/Chicago', now)).toEqual({ date: '2026-12-06', time: '23:30' });
        expect(wallClockNow('UTC', now)).toEqual({ date: '2026-12-07', time: '05:30' });
    });

    it('prints midnight as 00:00, never 24:00', () => {
        const now = new Date('2026-12-07T06:00:00Z');

        expect(wallClockNow('America/Chicago', now)).toEqual({ date: '2026-12-07', time: '00:00' });
    });

    it('treats a day before today as past and today as bookable', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-07T05:30:00Z'));

        expect(isPastDate('2026-12-05', 'America/Chicago')).toBe(true);
        // Today in Chicago is still Dec 6 even though UTC already says Dec 7.
        expect(isPastDate('2026-12-06', 'America/Chicago')).toBe(false);
        expect(isPastDate('2026-12-06', 'UTC')).toBe(true);
    });

    it('treats the current minute and earlier as past for a start time', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-07T16:00:30Z')); // 10:00:30 in Chicago

        expect(isPastWallClock('2026-12-07', '09:59', 'America/Chicago')).toBe(true);
        expect(isPastWallClock('2026-12-07', '10:00', 'America/Chicago')).toBe(true);
        expect(isPastWallClock('2026-12-07', '10:01', 'America/Chicago')).toBe(false);
        expect(isPastWallClock('2026-12-08', '00:00', 'America/Chicago')).toBe(false);
        expect(isPastWallClock('2026-12-06', '23:59', 'America/Chicago')).toBe(true);
    });
});

describe('formatUtcDateTime', () => {
    it('renders the UTC calendar day even when the instant is tomorrow locally', () => {
        const formatted = formatUtcDateTime('2026-11-27T02:00:00+00:00');

        expect(formatted).toContain('Nov 27, 2026');
        expect(formatted).toContain('UTC');
    });
});

describe('formatWallClockDateTime', () => {
    it('keeps the wall clock encoded by the server offset', () => {
        const formatted = formatWallClockDateTime('2026-11-28T10:00:00-05:00', 'en-US', {
            hour: 'numeric',
            minute: '2-digit',
            hour12: false,
        });

        expect(formatted).toBe('10:00');
    });

    it('returns an empty string for a missing value', () => {
        expect(formatWallClockDateTime(null)).toBe('');
    });
});
