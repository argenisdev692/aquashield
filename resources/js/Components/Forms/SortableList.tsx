/**
 * SortableList — generic reorderable list for a client-owned ordered
 * collection (pipeline stages, line items, a photo gallery).
 *
 * Reordering is deliberate here: the array is the draft the user edits and
 * submits, not a page of server rows. Never use this on a paginated
 * server-owned list — that belongs to the DataTable and the URL state.
 *
 * Built on `@dnd-kit/react`, so every input method is covered by the library:
 * mouse and pen (immediate on the grip; after 5 px when `handle` is false, so a
 * click on the content stays a click), touch (a 250 ms press, so the page still
 * scrolls), and keyboard
 * (focus the handle, Space or Enter to pick up, arrow keys to move, Space or
 * Enter to drop, Escape to cancel) with its own screen-reader announcements.
 * The earlier/later (or up/down) buttons stay as the non-drag alternative the
 * WCAG 2.2 "dragging movements" criterion asks for, and a polite live region
 * announces what they do.
 */
import { KeyboardSensor, PointerActivationConstraints, PointerSensor } from '@dnd-kit/dom';
import { DragDropProvider } from '@dnd-kit/react';
import { isSortable, useSortable } from '@dnd-kit/react/sortable';
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, GripVertical } from 'lucide-react';
import { useReducedMotion } from 'framer-motion';
import { useState } from 'react';
import { PHOTO_GRID } from '@/Components/ImagePreview';
import { cn } from '@/lib/utils';

export interface SortableItem {
    id: string | number;
}

interface SortableListProps<T extends SortableItem> {
    items: T[];
    onChange: (items: T[]) => void;
    renderItem: (item: T, index: number) => React.ReactNode;
    itemLabel?: (item: T) => string;
    /**
     * `grid` lays the items out as cards (an image gallery): the content on
     * top, the grip, the move buttons and `renderActions` in a row below it.
     * `stack` is for tall items with their own controls (a form section): the
     * grip, `renderHeader` and the buttons on top, the content below. Only the
     * grip starts a drag there.
     */
    layout?: 'list' | 'grid' | 'stack';
    /** The title line of a `stack` item. */
    renderHeader?: (item: T, index: number) => React.ReactNode;
    /** Extra per-item controls, after the move buttons (for example "Remove"). */
    renderActions?: (item: T, index: number) => React.ReactNode;
    /**
     * Controls drawn over the content (position them `absolute`). They sit
     * outside the drag handle, so a press on one never starts a drag.
     */
    renderOverlay?: (item: T, index: number) => React.ReactNode;
    disabled?: boolean;
    /**
     * `true` (default): only the grip starts a drag. `false`: the rendered
     * content is the handle, which suits a card whose picture is the target.
     */
    handle?: boolean;
    emptyText?: string;
    label?: string;
    className?: string;
}

interface SortableRowProps {
    id: string | number;
    index: number;
    count: number;
    name: string;
    grid: boolean;
    stack: boolean;
    header: React.ReactNode;
    handle: boolean;
    disabled: boolean;
    reduceMotion: boolean;
    content: React.ReactNode;
    actions: React.ReactNode;
    overlay: React.ReactNode;
    onMove: (from: number, to: number) => void;
}

/** When the content itself is the handle, a click on it must stay a click. */
const CLICK_SAFE_SENSORS = [
    PointerSensor.configure({
        activationConstraints: (event) =>
            event.pointerType === 'touch'
                ? [new PointerActivationConstraints.Delay({ value: 250, tolerance: 5 })]
                : [new PointerActivationConstraints.Distance({ value: 5 })],
    }),
    KeyboardSensor,
];

const MOVE_BUTTON =
    'flex size-7 items-center justify-center rounded-sm text-surface-500 transition-colors duration-150 hover:text-surface-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent disabled:pointer-events-none disabled:opacity-30 motion-reduce:transition-none dark:text-surface-300 dark:hover:text-surface-0';

function SortableRow({
    id,
    index,
    count,
    name,
    grid,
    stack,
    header,
    handle,
    disabled,
    reduceMotion,
    content,
    actions,
    overlay,
    onMove,
}: SortableRowProps) {
    const { ref, handleRef, isDragSource } = useSortable({
        id,
        index,
        disabled,
        // `idle` also animates a move made with the buttons, not only a drag.
        transition: reduceMotion
            ? null
            : { duration: 250, easing: 'cubic-bezier(0.25, 1, 0.5, 1)', idle: true },
    });

    return (
        <div
            ref={ref}
            role="listitem"
            className={cn(
                'flex items-center rounded-md border border-surface-300 bg-surface-0 transition-[color,background-color,border-color,box-shadow] duration-150 motion-reduce:transition-none',
                'dark:border-surface-700 dark:bg-surface-900',
                grid && 'flex-wrap gap-2 p-2',
                stack && 'flex-wrap gap-3 rounded-xl p-4',
                !grid && !stack && 'gap-3 px-3 py-2',
                isDragSource && 'shadow-lg ring-2 ring-aq-accent',
                // A stack holds whole forms: dimming them on every save would flash.
                disabled && !stack && 'opacity-50',
            )}
        >
            {handle ? (
                <button
                    ref={handleRef}
                    type="button"
                    disabled={disabled}
                    aria-label={`Reorder ${name}`}
                    title="Drag, or press Space and use the arrow keys"
                    className="cursor-grab rounded-sm text-surface-500 transition-colors duration-150 hover:text-surface-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent active:cursor-grabbing disabled:cursor-not-allowed motion-reduce:transition-none dark:text-surface-300 dark:hover:text-surface-0"
                >
                    <GripVertical className="size-4" aria-hidden="true" />
                </button>
            ) : null}

            {stack ? (
                <div className="min-w-0 flex-1">{header}</div>
            ) : (
                <div className={cn('relative min-w-0 flex-1', grid && 'order-first basis-full')}>
                    <div
                        ref={handle ? undefined : handleRef}
                        className={cn(
                            'rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent',
                            !handle && !disabled && 'cursor-grab active:cursor-grabbing',
                        )}
                    >
                        {content}
                    </div>
                    {overlay}
                </div>
            )}

            <div className={cn('flex shrink-0 items-center gap-0.5', grid && 'ml-auto')}>
                <button
                    type="button"
                    disabled={disabled || index === 0}
                    aria-label={`Move ${name} ${grid ? 'earlier' : 'up'}`}
                    className={MOVE_BUTTON}
                    onClick={() => onMove(index, index - 1)}
                >
                    {grid ? (
                        <ArrowLeft className="size-3.5" aria-hidden="true" />
                    ) : (
                        <ArrowUp className="size-3.5" aria-hidden="true" />
                    )}
                </button>

                <button
                    type="button"
                    disabled={disabled || index === count - 1}
                    aria-label={`Move ${name} ${grid ? 'later' : 'down'}`}
                    className={MOVE_BUTTON}
                    onClick={() => onMove(index, index + 1)}
                >
                    {grid ? (
                        <ArrowRight className="size-3.5" aria-hidden="true" />
                    ) : (
                        <ArrowDown className="size-3.5" aria-hidden="true" />
                    )}
                </button>

                {actions}
            </div>

            {stack ? <div className="min-w-0 basis-full">{content}</div> : null}
        </div>
    );
}

export default function SortableList<T extends SortableItem>({
    items,
    onChange,
    renderItem,
    itemLabel,
    layout = 'list',
    renderHeader,
    renderActions,
    renderOverlay,
    disabled = false,
    handle = true,
    emptyText = 'Nothing to sort yet.',
    label = 'Sortable list',
    className,
}: SortableListProps<T>) {
    const grid = layout === 'grid';
    const stack = layout === 'stack';
    const reduceMotion = useReducedMotion() ?? false;
    const [announcement, setAnnouncement] = useState('');

    const nameOf = (item: T, index: number): string => itemLabel?.(item) ?? `Item ${index + 1}`;

    const reorder = (from: number, to: number): T[] | null => {
        if (from === to || from < 0 || to < 0 || from >= items.length || to >= items.length) {
            return null;
        }

        const next = [...items];
        const [moved] = next.splice(from, 1);

        if (moved === undefined) {
            return null;
        }

        next.splice(to, 0, moved);

        return next;
    };

    /** The buttons: the library announces a drag itself, so only these need words. */
    const moveWithButton = (from: number, to: number): void => {
        const next = reorder(from, to);
        const moved = items[from];

        if (next === null || moved === undefined) {
            return;
        }

        onChange(next);
        setAnnouncement(`Moved ${nameOf(moved, from)} to position ${to + 1} of ${next.length}.`);
    };

    return (
        <div className={cn('w-full', className)}>
            <DragDropProvider
                sensors={handle || stack ? undefined : CLICK_SAFE_SENSORS}
                onDragEnd={(event) => {
                    if (event.canceled) {
                        return;
                    }

                    const { source } = event.operation;

                    if (isSortable(source)) {
                        const next = reorder(source.initialIndex, source.index);

                        if (next !== null) {
                            onChange(next);
                        }
                    }
                }}
            >
                <div
                    role="list"
                    aria-label={label}
                    className={cn(
                        grid ? PHOTO_GRID : 'flex flex-col',
                        !grid && (stack ? 'gap-4' : 'gap-2'),
                    )}
                >
                    {items.map((item, index) => (
                        <SortableRow
                            key={item.id}
                            id={item.id}
                            index={index}
                            count={items.length}
                            name={nameOf(item, index)}
                            grid={grid}
                            stack={stack}
                            header={renderHeader?.(item, index)}
                            handle={handle || stack}
                            disabled={disabled}
                            reduceMotion={reduceMotion}
                            content={renderItem(item, index)}
                            actions={renderActions?.(item, index)}
                            overlay={renderOverlay?.(item, index)}
                            onMove={moveWithButton}
                        />
                    ))}
                </div>
            </DragDropProvider>

            {items.length === 0 && (
                <p className="py-6 text-center text-sm text-surface-500 dark:text-surface-300">
                    {emptyText}
                </p>
            )}

            <p className="sr-only" aria-live="polite">
                {announcement}
            </p>
        </div>
    );
}
