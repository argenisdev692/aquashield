// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import type { TableFilters } from '@/lib/table';
import CrudFilters, { type CrudFilterDef } from './CrudFilters';

beforeAll(() => {
    // cmdk measures and scrolls its list; jsdom does neither.
    globalThis.ResizeObserver = class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };
    Element.prototype.scrollIntoView = () => undefined;
});

afterEach(cleanup);

describe('CrudFilters text filter', () => {
    it('leaves focus in the box after clearing it', async () => {
        render(
            <CrudFilters
                defs={[{ key: 'state', label: 'State', type: 'text' }]}
                state={{ page: 1, perPage: 15, search: '', sort: null, filters: {} }}
                onChange={vi.fn<() => void>()}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Filters' }));
        const input = await screen.findByRole('textbox', { name: 'State' });
        fireEvent.change(input, { target: { value: 'TX' } });

        const clear = screen.getByRole('button', { name: 'Clear State' });
        clear.focus();
        fireEvent.click(clear);

        expect((input as HTMLInputElement).value).toBe('');
        expect(document.activeElement).toBe(input);
    });
});

describe('CrudFilters clear buttons', () => {
    const owners = [{ value: 'a', label: 'Ana' }];

    it.each([
        {
            name: 'a searchable select',
            def: {
                key: 'owner',
                label: 'Owner',
                type: 'select',
                searchable: true,
                options: owners,
            },
            filters: { owner: 'a' },
            button: 'Clear Owner',
            target: () => screen.getByRole('combobox', { name: 'Search Owner' }),
        },
        {
            name: 'a multi-select',
            def: { key: 'owner', label: 'Owner', type: 'multi-select', options: owners },
            filters: { owner: ['a'] },
            button: 'Clear owner',
            target: () => screen.getByRole('combobox', { name: 'Search Owner' }),
        },
        {
            name: 'a date range',
            def: { key: 'added', label: 'Added', type: 'date-range' },
            filters: { date_from: '2026-12-01' },
            button: 'Clear Added',
            target: () => screen.getByLabelText('Added from'),
        },
    ] satisfies {
        name: string;
        def: CrudFilterDef;
        filters: TableFilters;
        button: string;
        target: () => HTMLElement;
    }[])('leaves focus in $name after clearing it', ({ def, filters, button, target }) => {
        render(
            <CrudFilters
                defs={[def]}
                state={{ page: 1, perPage: 15, search: '', sort: null, filters }}
                onChange={vi.fn<() => void>()}
            />,
        );
        fireEvent.click(screen.getByRole('button', { name: /^Filters/ }));
        // The panel's own button, not the chip of the same name outside it.
        const clear = within(screen.getByRole('dialog')).getByRole('button', { name: button });
        clear.focus();
        fireEvent.click(clear);

        expect(clear.isConnected).toBe(false);
        expect(document.activeElement).toBe(target());
    });
});

describe('CrudFilters while the table is loading', () => {
    it('keeps the trigger focusable, and does not open', () => {
        render(
            <CrudFilters
                defs={[{ key: 'state', label: 'State', type: 'text' }]}
                state={{ page: 1, perPage: 15, search: '', sort: null, filters: {} }}
                onChange={vi.fn<() => void>()}
                disabled
            />,
        );
        const trigger = screen.getByRole('button', { name: 'Filters' });

        fireEvent.mouseDown(trigger);
        fireEvent.click(trigger);

        expect(trigger.hasAttribute('disabled')).toBe(false);
        expect(trigger.getAttribute('aria-disabled')).toBe('true');
        expect(screen.queryByRole('textbox', { name: 'State' })).toBeNull();
    });
});
