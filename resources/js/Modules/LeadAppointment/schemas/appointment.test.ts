import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { appointmentFormSchema, rescheduleSchema, type AppointmentFormValues } from './appointment';

/** 10:00 in Chicago (UTC-6), 11:00 in New York, on Monday 2026-12-07. */
const NOW = new Date('2026-12-07T16:00:00Z');

const valid: AppointmentFormValues = {
    lead_uuid: '0198f6c0-0000-7000-8000-000000000001',
    kind: 'inspection',
    date: '2026-12-08',
    time: '09:00',
    duration_minutes: 60,
    region: '',
    is_emergency: false,
    notes: '',
};

const issuesFor = (result: { success: boolean; error?: { issues: { path: PropertyKey[] }[] } }) =>
    (result.error?.issues ?? []).map((issue) => String(issue.path[0]));

describe('appointmentFormSchema past-start rule', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(NOW);
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    const schema = appointmentFormSchema('America/Chicago');

    it('accepts a future start', () => {
        expect(schema.safeParse(valid).success).toBe(true);
    });

    it('rejects a day before today on the date field', () => {
        const result = schema.safeParse({ ...valid, date: '2026-12-06' });

        expect(result.success).toBe(false);
        expect(issuesFor(result)).toEqual(['date']);
    });

    it('rejects an elapsed time today on the time field, not the date', () => {
        const result = schema.safeParse({ ...valid, date: '2026-12-07', time: '09:00' });

        expect(result.success).toBe(false);
        expect(issuesFor(result)).toEqual(['time']);
    });

    it('accepts a later time today', () => {
        expect(schema.safeParse({ ...valid, date: '2026-12-07', time: '10:30' }).success).toBe(
            true,
        );
    });

    it('lets the picked region decide the zone over the fallback', () => {
        // 10:30 is still ahead in Chicago (10:00 now) but behind in New York (11:00 now).
        const input = { ...valid, date: '2026-12-07', time: '10:30' };

        expect(schema.safeParse({ ...input, region: '' }).success).toBe(true);
        expect(schema.safeParse({ ...input, region: 'florida' }).success).toBe(false);
    });

    it('does not double-report an empty date', () => {
        const result = schema.safeParse({ ...valid, date: '' });

        expect(issuesFor(result)).toEqual(['date']);
    });
});

describe('rescheduleSchema past-start rule', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(NOW);
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    const values = {
        date: '2026-12-08',
        time: '09:00',
        duration_minutes: 60,
        reason: 'Customer asked for a later window',
    };

    it('accepts a future slot in the appointment zone', () => {
        expect(rescheduleSchema('America/Chicago').safeParse(values).success).toBe(true);
    });

    it('rejects keeping an overdue slot', () => {
        const result = rescheduleSchema('America/Chicago').safeParse({
            ...values,
            date: '2026-12-01',
        });

        expect(result.success).toBe(false);
        expect(issuesFor(result)).toEqual(['date']);
    });
});
