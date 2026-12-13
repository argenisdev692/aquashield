// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { HttpRequestError } from '@/lib/http';
import FilterSelectField from './FilterSelectField';
import type { SelectOption } from './types';

type Fetcher = (query: string, signal: AbortSignal) => Promise<SelectOption[]>;

const field = (fetcher: Fetcher) => (
    <FilterSelectField
        label="Customer"
        name="customers.0.customer_uuid"
        value={null}
        onChange={() => undefined}
        fetcher={fetcher}
        emptyText="No customers found."
    />
);

const open = (): void => {
    fireEvent.click(screen.getByRole('combobox', { name: 'Customer' }));
};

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

describe('FilterSelectField with a remote list', () => {
    it('says the list could not be loaded, never that there is nothing to find', async () => {
        const fetcher = vi.fn<Fetcher>().mockRejectedValue(new TypeError('Failed to fetch'));
        render(field(fetcher));
        open();

        const alert = await screen.findByRole('alert');
        expect(alert.textContent).toContain('could not be loaded');
        expect(alert.textContent).not.toContain('Failed to fetch');
        expect(screen.queryByText('No customers found.')).toBeNull();
    });

    it('explains a throttled request and loads the list again on request', async () => {
        const fetcher = vi
            .fn<Fetcher>()
            .mockRejectedValueOnce(new HttpRequestError('Too Many Attempts.', 429))
            .mockResolvedValue([{ value: 'a', label: 'Ana Ruiz' }]);
        render(field(fetcher));
        open();

        expect((await screen.findByRole('alert')).textContent).toContain('Too many attempts');

        fireEvent.click(screen.getByRole('button', { name: 'Try again' }));

        expect(await screen.findByRole('option', { name: /Ana Ruiz/ })).toBeTruthy();
        expect(screen.queryByRole('alert')).toBeNull();
        // cmdk names its input from `label`; an `aria-label` alone is overridden.
        expect(document.activeElement).toBe(
            screen.getByRole('combobox', { name: 'Search Customer' }),
        );
    });

    it('can be focused by its field name, as the error summary does', () => {
        render(field(vi.fn<Fetcher>()));

        expect(screen.getByRole('combobox', { name: 'Customer' }).getAttribute('data-field')).toBe(
            'customers.0.customer_uuid',
        );
    });
});
