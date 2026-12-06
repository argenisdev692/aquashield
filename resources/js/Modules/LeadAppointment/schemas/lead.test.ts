import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { emptyLeadFormValues, leadFormSchema, leadFormSchemaFor } from './lead';

const base = { ...emptyLeadFormValues, first_name: 'Ada', last_name: 'Lovelace', email: 'a@b.co' };

const failedFields = (result: {
    success: boolean;
    error?: { issues: { path: PropertyKey[] }[] };
}) => (result.error?.issues ?? []).map((issue) => String(issue.path[0]));

describe('lead date rules', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-01-10T18:00:00Z')); // noon in Houston
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('refuses a past follow-up or inspection date on a new lead', () => {
        const result = leadFormSchema.safeParse({
            ...base,
            follow_up_date: '2026-01-09',
            inspection_date: '2026-01-02',
        });

        expect(failedFields(result)).toEqual(['follow_up_date', 'inspection_date']);
    });

    it('accepts today and later, and an empty date', () => {
        expect(
            leadFormSchema.safeParse({ ...base, follow_up_date: '2026-01-10', inspection_date: '' })
                .success,
        ).toBe(true);
    });

    it('lets an old lead keep the past dates it already holds', () => {
        const editing = leadFormSchemaFor({
            follow_up_date: '2025-11-01',
            inspection_date: '2025-11-05',
        });

        expect(
            editing.safeParse({
                ...base,
                follow_up_date: '2025-11-01',
                inspection_date: '2025-11-05',
            }).success,
        ).toBe(true);
    });

    it('refuses changing a date to another past day, but accepts a future one', () => {
        const editing = leadFormSchemaFor({ follow_up_date: '2025-11-01', inspection_date: '' });

        expect(failedFields(editing.safeParse({ ...base, follow_up_date: '2025-12-01' }))).toEqual([
            'follow_up_date',
        ]);
        expect(editing.safeParse({ ...base, follow_up_date: '2026-02-01' }).success).toBe(true);
    });

    it('reads "today" in the lead region, not the browser zone', () => {
        // 03:00 UTC Jan 11 is still the evening of Jan 10 in Houston.
        vi.setSystemTime(new Date('2026-01-11T03:00:00Z'));

        expect(
            leadFormSchema.safeParse({ ...base, region: 'houston', follow_up_date: '2026-01-10' })
                .success,
        ).toBe(true);
        expect(
            leadFormSchema.safeParse({ ...base, region: 'houston', follow_up_date: '2026-01-09' })
                .success,
        ).toBe(false);
    });
});
