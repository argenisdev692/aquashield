// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import type { SimpleColumn } from '@/lib/data-table';
import DataTableKit from './DataTableKit';

/*
 * Its own file: the main suite runs on fake timers, and Base UI moves focus on
 * an animation frame.
 */
interface Row {
    uuid: string;
    name: string;
}

const columns: SimpleColumn<Row>[] = [{ accessorKey: 'name', header: 'Name' }];

const kit = (handlers: {
    onBulkDelete?: (rows: Row[]) => void;
    onBulkRestore?: (rows: Row[]) => void;
}) => (
    <DataTableKit
        columns={columns}
        data={[{ uuid: '1', name: 'Ada' }]}
        total={1}
        page={1}
        perPage={15}
        setPage={() => undefined}
        setPerPage={() => undefined}
        search=""
        setSearch={() => undefined}
        sort={null}
        setSort={() => undefined}
        {...handlers}
    />
);

const settle = (): Promise<void> =>
    act(() => new Promise<void>((resolve) => setTimeout(resolve, 100)));

const selectRow = (): void => {
    const [, rowCheckbox] = screen.getAllByRole('checkbox');

    fireEvent.click(rowCheckbox);
};

const region = (): HTMLElement => screen.getByRole('region', { name: 'Data table' });

afterEach(cleanup);

describe('DataTableKit focus after a bulk action', () => {
    it('lands on the table once a delete is confirmed: the bulk bar is about to go', async () => {
        render(kit({ onBulkDelete: vi.fn<(rows: Row[]) => void>() }));

        selectRow();
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        await settle();
        fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Delete' }));
        await settle();

        expect(document.activeElement).toBe(region());
    });

    it('returns to the opener when the delete is cancelled', async () => {
        render(kit({ onBulkDelete: vi.fn<(rows: Row[]) => void>() }));

        selectRow();
        const opener = screen.getByRole('button', { name: 'Delete' });
        opener.focus();
        fireEvent.click(opener);
        await settle();
        fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Cancel' }));
        await settle();

        expect(document.activeElement).toBe(opener);
    });

    it('lands on the table after a restore, which needs no confirmation', () => {
        render(kit({ onBulkRestore: vi.fn<(rows: Row[]) => void>() }));

        selectRow();
        fireEvent.click(screen.getByRole('button', { name: 'Restore' }));

        expect(document.activeElement).toBe(region());
    });
});
