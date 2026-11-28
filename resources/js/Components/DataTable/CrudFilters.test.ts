// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { blankFilterPatch, buildFilterChips, presetRange, type CrudFilterDef } from './CrudFilters';
import type { TableFilters } from '@/lib/table';

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-11-27T02:00:00Z'));
});

afterEach(() => {
    vi.useRealTimers();
});

describe('date presets', () => {
    it('builds UTC calendar ranges independently of the browser timezone', () => {
        expect(presetRange('last7', 'UTC')).toEqual({ from: '2026-11-21', to: '2026-11-27' });
        expect(presetRange('last30', 'UTC')).toEqual({ from: '2026-10-29', to: '2026-11-27' });
        expect(presetRange('month', 'UTC')).toEqual({ from: '2026-11-01', to: '2026-11-27' });
        expect(presetRange('year', 'UTC')).toEqual({ from: '2026-01-01', to: '2026-11-27' });
        expect(presetRange('all', 'UTC')).toEqual({ from: null, to: null });
    });
});

const defs: CrudFilterDef[] = [
    {
        key: 'status',
        label: 'Status',
        type: 'select',
        options: [{ value: 'active', label: 'Active' }],
    },
    { key: 'recorded', label: 'Recorded', type: 'date-range' },
];

describe('filter chips', () => {
    it('exposes an undeclared filter key and hides transport metadata', () => {
        const onChange = vi.fn<(patch: TableFilters) => void>();
        const chips = buildFilterChips(
            defs,
            { status: 'active', subject_type: 'Backup', timezone: 'UTC' },
            onChange,
        );
        const unknown = chips.find((chip) => chip.label === 'subject_type: Backup');

        expect(unknown).toBeTruthy();
        expect(chips.some((chip) => chip.label.includes('timezone'))).toBe(false);

        unknown?.onRemove();

        expect(onChange).toHaveBeenCalledWith({ subject_type: null });
    });

    it('clears unknown filters together with the declared ones', () => {
        expect(
            blankFilterPatch(defs, {
                status: 'active',
                subject_type: 'Backup',
                timezone: 'UTC',
            }),
        ).toMatchObject({
            status: null,
            date_from: null,
            date_to: null,
            subject_type: null,
            timezone: null,
        });
    });
});
