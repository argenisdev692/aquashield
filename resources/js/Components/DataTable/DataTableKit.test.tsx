// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { a11yViolations } from '@/test/a11y';
import type { SimpleColumn } from '@/lib/data-table';
import DataTableKit from './DataTableKit';

/**
 * The search box is local while the query is a page visit. Without the
 * debounce every keystroke called `router.visit`, cancelled the previous one
 * and made the table flicker; with a naive sync, a late server echo could
 * overwrite what the user was still typing. These three behaviours are the
 * whole reason the component owns a draft.
 */
interface Row {
    uuid: string;
    name: string;
    /** Mirrors the soft-deleted state the page classifies via `rowState`. */
    deleted?: boolean;
}

const columns: SimpleColumn<Row>[] = [{ accessorKey: 'name', header: 'Name', sortable: true }];

const data: Row[] = [
    { uuid: '1', name: 'Ada' },
    { uuid: '2', name: 'Grace' },
];

const createProps = () => ({
    columns,
    data,
    total: data.length,
    page: 1,
    perPage: 15,
    setPage: vi.fn<(page: number) => void>(),
    setPerPage: vi.fn<(perPage: number) => void>(),
    search: '',
    setSearch: vi.fn<(search: string) => void>(),
    sort: null,
    setSort: vi.fn<(sort: { field: string; direction: 'asc' | 'desc' } | null) => void>(),
});

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

const searchInput = (): HTMLElement => screen.getByRole('textbox', { name: /search/i });

describe('DataTableKit search', () => {
    it('debounces the visit instead of firing per keystroke', () => {
        const props = createProps();

        render(<DataTableKit {...props} />);

        fireEvent.change(searchInput(), { target: { value: 'ac' } });

        act(() => {
            vi.advanceTimersByTime(299);
        });

        expect(props.setSearch).not.toHaveBeenCalled();

        act(() => {
            vi.advanceTimersByTime(1);
        });

        expect(props.setSearch).toHaveBeenCalledTimes(1);
        expect(props.setSearch).toHaveBeenCalledWith('ac');
    });

    it('keeps the space being typed when the server echoes the trimmed search', () => {
        const props = createProps();
        const { rerender } = render(<DataTableKit {...props} />);

        fireEvent.change(searchInput(), { target: { value: 'ada ' } });
        act(() => {
            vi.advanceTimersByTime(300);
        });
        rerender(<DataTableKit {...props} search="ada" />);

        expect((searchInput() as HTMLInputElement).value).toBe('ada ');
    });

    it('leaves focus in the box after clearing it', () => {
        render(<DataTableKit {...createProps()} />);
        fireEvent.change(searchInput(), { target: { value: 'ada' } });

        const clear = screen.getByRole('button', { name: 'Clear search' });
        clear.focus();
        fireEvent.click(clear);

        expect(document.activeElement).toBe(searchInput());
    });

    it('waits for the minimum length and never sends a single character', () => {
        const props = createProps();

        render(<DataTableKit {...props} />);

        fireEvent.change(searchInput(), { target: { value: 'a' } });

        act(() => {
            vi.advanceTimersByTime(5_000);
        });

        expect(props.setSearch).not.toHaveBeenCalled();
    });

    it('clears a committed search when the draft drops below the minimum', () => {
        const props = createProps();

        render(<DataTableKit {...props} search="acme" />);

        fireEvent.change(searchInput(), { target: { value: 'a' } });

        act(() => {
            vi.advanceTimersByTime(300);
        });

        expect(props.setSearch).toHaveBeenCalledWith('');
    });

    it('does not re-send the value the server just echoed back', () => {
        const props = createProps();

        const { rerender } = render(<DataTableKit {...props} />);

        fireEvent.change(searchInput(), { target: { value: 'acme' } });

        act(() => {
            vi.advanceTimersByTime(300);
        });

        expect(props.setSearch).toHaveBeenCalledTimes(1);

        // The visit lands; the URL now echoes the search back as a prop.
        rerender(<DataTableKit {...props} search="acme" />);

        act(() => {
            vi.advanceTimersByTime(5_000);
        });

        expect(props.setSearch).toHaveBeenCalledTimes(1);
    });

    it('adopts a search that changed outside the input (reset or saved view)', () => {
        const props = createProps();

        const { rerender } = render(<DataTableKit {...props} search="acme" />);

        expect((searchInput() as HTMLInputElement).value).toBe('acme');

        rerender(<DataTableKit {...props} search="" />);

        expect((searchInput() as HTMLInputElement).value).toBe('');
    });
});

describe('DataTableKit accessibility', () => {
    it('has no structural violations with selection, search and the toolbar', async () => {
        // axe schedules its traversal on timers; this file installs fake ones
        // for the debounce suite, which would leave `axe.run` pending forever.
        vi.useRealTimers();

        const { container } = render(
            <DataTableKit
                {...createProps()}
                title="All users"
                description="Staff accounts and their lifecycle state."
                onBulkDelete={vi.fn<(rows: Row[]) => void>()}
                selectionLabel={(row) => row.name}
                rowActions={() => <button type="button">Open</button>}
            />,
        );

        expect(await a11yViolations(container)).toEqual([]);
    }, 15_000);

    it('exposes the table scroller and loading state to assistive technology', () => {
        const { container } = render(<DataTableKit {...createProps()} title="All leads" loading />);

        const region = screen.getByRole('region', { name: 'All leads' });

        expect(region.getAttribute('tabindex')).toBe('0');
        expect(screen.getByRole('status').textContent).toContain('Loading table rows');
        expect(container.querySelector('section')?.getAttribute('aria-busy')).toBe('true');
    });
});

describe('DataTableKit pagination', () => {
    it('offers a way back when the current page is empty', () => {
        const props = createProps();
        const setPage = vi.fn<(page: number) => void>();

        render(
            <DataTableKit
                {...props}
                data={[]}
                total={15}
                page={2}
                perPage={15}
                setPage={setPage}
            />,
        );

        expect(screen.getByText('This page is empty')).toBeTruthy();
        expect(screen.queryByText('No records yet')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Go to page 1' }));

        expect(setPage).toHaveBeenCalledWith(1);
    });

    it('locks paging while a write is in flight: leaving the page would cancel it', () => {
        const props = createProps();
        render(<DataTableKit {...props} total={45} page={2} busy />);

        for (const name of ['Previous page', 'Next page']) {
            const button = screen.getByRole('button', { name });
            fireEvent.click(button);
            expect(button.getAttribute('aria-disabled')).toBe('true');
        }

        expect(props.setPage).not.toHaveBeenCalled();
    });
});

/*
 * A browser drops focus to <body> when the focused control gets the native
 * `disabled` attribute (jsdom does not), so a control that locks while the
 * table loads must stay focusable and merely refuse to act.
 */
describe('DataTableKit keeps focus while it is locked', () => {
    it.each(['loading', 'busy'] as const)('leaves every control focusable while %s', (flag) => {
        const props = createProps();
        render(
            <DataTableKit
                {...props}
                total={45}
                page={2}
                exportHref={() => '/export'}
                {...{ [flag]: true }}
            />,
        );

        for (const name of ['Previous page', 'Next page', 'Name', /Export/]) {
            const button = screen.getByRole('button', { name });
            expect(button.hasAttribute('disabled')).toBe(false);
            expect(button.getAttribute('aria-disabled')).toBe('true');
            fireEvent.mouseDown(button);
            fireEvent.click(button);
        }

        const size = screen.getByRole('combobox', { name: 'Rows per page' });
        expect(size.hasAttribute('disabled')).toBe(false);
        expect(size.getAttribute('aria-readonly')).toBe('true');
        expect(screen.queryByRole('menu')).toBeNull();
        expect(props.setPage).not.toHaveBeenCalled();
        expect(props.setSort).not.toHaveBeenCalled();
    });
});

describe('DataTableKit selection', () => {
    it('renders page-specific recovery copy in the bulk-delete confirmation', () => {
        render(
            <DataTableKit
                {...createProps()}
                onBulkDelete={vi.fn<(rows: Row[]) => void>()}
                deleteDescription="Quarantined archives can be restored until their retention window expires."
            />,
        );

        const [, firstRowCheckbox] = screen.getAllByRole('checkbox');
        fireEvent.click(firstRowCheckbox);
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));

        expect(
            screen.getByText(
                'Quarantined archives can be restored until their retention window expires.',
            ),
        ).toBeTruthy();
    });

    it('clears the page selection when the server replaces the rows', () => {
        const props = createProps();
        const onSelectionChange = vi.fn<(ids: string[], rows: Row[]) => void>();

        const { rerender } = render(
            <DataTableKit
                {...props}
                onBulkDelete={vi.fn<(rows: Row[]) => void>()}
                selectionLabel={(row) => row.name}
                onSelectionChange={onSelectionChange}
            />,
        );

        const [, firstRowCheckbox] = screen.getAllByRole('checkbox');

        fireEvent.click(firstRowCheckbox);

        expect(onSelectionChange).toHaveBeenLastCalledWith(['1'], [data[0]]);

        // A new page (or a refetch) hands over a different array identity.
        rerender(
            <DataTableKit
                {...props}
                data={[{ uuid: '9', name: 'Hedy' }]}
                onBulkDelete={vi.fn<(rows: Row[]) => void>()}
                selectionLabel={(row) => row.name}
                onSelectionChange={onSelectionChange}
            />,
        );

        expect(onSelectionChange).toHaveBeenLastCalledWith([], []);
    });

    it('offers only the action the selected rows can take', () => {
        render(
            <DataTableKit
                {...createProps()}
                data={[{ uuid: '2', name: 'Grace', deleted: true }]}
                total={1}
                rowState={(row) => (row.deleted === true ? 'deleted' : 'default')}
                onBulkDelete={vi.fn<(rows: Row[]) => void>()}
                onBulkRestore={vi.fn<(rows: Row[]) => void>()}
                selectionLabel={(row) => row.name}
            />,
        );

        const [, rowCheckbox] = screen.getAllByRole('checkbox');

        fireEvent.click(rowCheckbox);

        expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull();
        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
    });

    it('sends only the rows the chosen bulk action applies to', () => {
        const onBulkDelete = vi.fn<(rows: Row[]) => void>();
        const onBulkRestore = vi.fn<(rows: Row[]) => void>();
        const mixed: Row[] = [
            { uuid: '1', name: 'Ada' },
            { uuid: '2', name: 'Grace', deleted: true },
        ];

        render(
            <DataTableKit
                {...createProps()}
                data={mixed}
                total={mixed.length}
                rowState={(row) => (row.deleted === true ? 'deleted' : 'default')}
                onBulkDelete={onBulkDelete}
                onBulkRestore={onBulkRestore}
                selectionLabel={(row) => row.name}
            />,
        );

        const [selectAll] = screen.getAllByRole('checkbox');

        fireEvent.click(selectAll);
        fireEvent.click(screen.getByRole('button', { name: 'Restore' }));

        expect(onBulkRestore).toHaveBeenCalledWith([mixed[1]]);

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));

        // The confirmation describes the rows that will actually change.
        expect(screen.getByText('Delete 1 record?')).toBeTruthy();

        const dialog = screen.getByRole('dialog');
        const confirm = within(dialog).getAllByRole('button', { name: 'Delete' }).at(-1);

        fireEvent.click(confirm as HTMLElement);

        expect(onBulkDelete).toHaveBeenCalledWith([mixed[0]]);
    });
});
