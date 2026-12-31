// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

type DropEvent = {
    canceled: boolean;
    operation: { source: { initialIndex: number; index: number } | null };
};

/*
 * jsdom has no layout and no pointer geometry, so a real drag cannot run here.
 * The library is replaced by a stub that hands the test its `onDragEnd`: what
 * is verified is what this component owns, the mapping from a finished drag to
 * the new order, and the buttons that stand in for dragging.
 */
const { dragEnd } = vi.hoisted(() => ({
    dragEnd: { current: null as ((event: DropEvent) => void) | null },
}));

vi.mock('@dnd-kit/react', () => ({
    DragDropProvider: ({
        children,
        onDragEnd,
    }: {
        children: ReactNode;
        onDragEnd: (event: DropEvent) => void;
    }) => {
        dragEnd.current = onDragEnd;

        return <>{children}</>;
    },
}));

vi.mock('@dnd-kit/react/sortable', () => ({
    useSortable: () => ({ ref: () => undefined, handleRef: () => undefined, isDragSource: false }),
    isSortable: (source: unknown): boolean =>
        typeof source === 'object' && source !== null && 'initialIndex' in source,
}));

import SortableList from './SortableList';

const items = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];
const ids = (list: { id: string }[]): string[] => list.map((item) => item.id);

const list = (
    onChange: (next: { id: string }[]) => void,
    props: Partial<React.ComponentProps<typeof SortableList<{ id: string }>>> = {},
) => (
    <SortableList
        items={items}
        onChange={onChange}
        renderItem={(item) => <span>{item.id}</span>}
        itemLabel={(item) => `row ${item.id}`}
        {...props}
    />
);

const drop = (event: DropEvent): void => {
    act(() => dragEnd.current?.(event));
};

beforeEach(() => {
    dragEnd.current = null;
});

afterEach(() => {
    cleanup();
});

describe('SortableList', () => {
    it('turns a finished drag into the new order', () => {
        const onChange = vi.fn<(next: { id: string }[]) => void>();
        render(list(onChange));

        drop({ canceled: false, operation: { source: { initialIndex: 0, index: 2 } } });

        expect(ids(onChange.mock.calls[0]?.[0] ?? [])).toEqual(['b', 'c', 'a']);
    });

    it('ignores a cancelled drag, a drop in place and a drop that is not a sortable', () => {
        const onChange = vi.fn<(next: { id: string }[]) => void>();
        render(list(onChange));

        drop({ canceled: true, operation: { source: { initialIndex: 0, index: 2 } } });
        drop({ canceled: false, operation: { source: { initialIndex: 1, index: 1 } } });
        drop({ canceled: false, operation: { source: null } });

        expect(onChange).not.toHaveBeenCalled();
    });

    it('moves with the buttons and says what it did', () => {
        const onChange = vi.fn<(next: { id: string }[]) => void>();
        render(list(onChange));

        expect(screen.getByRole('button', { name: 'Move row a up' }).hasAttribute('disabled')).toBe(
            true,
        );
        expect(
            screen.getByRole('button', { name: 'Move row c down' }).hasAttribute('disabled'),
        ).toBe(true);

        fireEvent.click(screen.getByRole('button', { name: 'Move row a down' }));

        expect(ids(onChange.mock.calls[0]?.[0] ?? [])).toEqual(['b', 'a', 'c']);
        expect(document.querySelector('[aria-live="polite"]')?.textContent).toBe(
            'Moved row a to position 2 of 3.',
        );
    });

    it('words the buttons for a grid as earlier and later', () => {
        render(list(vi.fn<(next: { id: string }[]) => void>(), { layout: 'grid' }));

        expect(screen.getByRole('button', { name: 'Move row b earlier' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Move row b later' })).toBeTruthy();
    });

    it('turns every control off while disabled', () => {
        render(list(vi.fn<(next: { id: string }[]) => void>(), { disabled: true }));

        for (const button of screen.getAllByRole('button')) {
            expect(button.hasAttribute('disabled')).toBe(true);
        }
    });

    it('has a grip per row, or none when the content is the handle', () => {
        const withGrip = render(list(vi.fn<(next: { id: string }[]) => void>()));
        expect(screen.getAllByRole('button', { name: /^Reorder row/ })).toHaveLength(3);
        withGrip.unmount();

        render(list(vi.fn<(next: { id: string }[]) => void>(), { handle: false }));
        expect(screen.queryAllByRole('button', { name: /^Reorder row/ })).toHaveLength(0);
    });

    it('renders per-row actions and the empty state', () => {
        const withActions = render(
            list(vi.fn<(next: { id: string }[]) => void>(), {
                renderActions: (item) => <button type="button">Remove {item.id}</button>,
            }),
        );
        expect(screen.getByRole('button', { name: 'Remove b' })).toBeTruthy();
        withActions.unmount();

        render(
            <SortableList
                items={[]}
                onChange={vi.fn<(next: { id: string }[]) => void>()}
                renderItem={() => null}
                emptyText="Nothing here."
            />,
        );
        expect(screen.getByText('Nothing here.')).toBeTruthy();
    });

    it('has no structural accessibility violations', async () => {
        const { container } = render(
            list(vi.fn<(next: { id: string }[]) => void>(), { layout: 'grid', label: 'Photos' }),
        );

        expect(await a11yViolations(container)).toEqual([]);
    });
});

describe('SortableList overlay', () => {
    it('draws overlay controls outside the content that drags', () => {
        const onChange = vi.fn<(next: { id: string }[]) => void>();
        render(
            list(onChange, {
                layout: 'grid',
                handle: false,
                renderOverlay: (item) => <button type="button">{`view ${item.id}`}</button>,
            }),
        );

        const handle = screen.getByText('a').parentElement as HTMLElement;
        const overlay = screen.getByRole('button', { name: 'view a' });

        expect(handle.contains(overlay)).toBe(false);
        expect(handle.parentElement?.contains(overlay)).toBe(true);
    });
});
