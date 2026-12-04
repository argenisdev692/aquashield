/**
 * One header popover: a badge, the latest records and a link to the full list.
 * The bell and the inbox share this recipe (Base UI Popover).
 */
import { useId, useState } from 'react';
import { Bell, Inbox } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { Popover, PopoverContent, PopoverTitle, PopoverTrigger } from '@/Components/ui/popover';
import { cn } from '@/lib/utils';

export interface InboxItem {
    id: string;
    title: string;
    body?: string;
    /** Pre-formatted time. */
    time: string;
    /** In-app destination; omit for a non-navigable entry. */
    href?: string;
    unread?: boolean;
}

interface HeaderInboxProps {
    kind: 'leads' | 'contacts';
    items?: readonly InboxItem[];
    /** The total waiting, which can exceed the items listed. */
    count?: number;
    footer?: { label: string; href: string };
}

const COPY = {
    leads: {
        label: 'New leads',
        icon: Bell,
        countWord: 'new',
        emptyTitle: 'No new leads',
        emptyBody: 'Leads still in the New stage appear here.',
    },
    contacts: {
        label: 'Contact inbox',
        icon: Inbox,
        countWord: 'unread',
        emptyTitle: 'No unread messages',
        emptyBody: 'Messages from the website contact form appear here.',
    },
} as const;

export default function HeaderInbox({ kind, items = [], count = 0, footer }: HeaderInboxProps) {
    const [open, setOpen] = useState(false);
    const triggerId = useId();
    const copy = COPY[kind];
    const Icon = copy.icon;

    return (
        <Popover open={open} onOpenChange={(next) => setOpen(next)} triggerId={triggerId}>
            <PopoverTrigger
                id={triggerId}
                type="button"
                className="relative grid size-9 place-items-center rounded-lg text-surface-600 transition-colors duration-150 hover:bg-surface-100 hover:text-surface-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-300 dark:hover:bg-surface-800 dark:hover:text-surface-0"
                aria-label={count > 0 ? `${copy.label}, ${count} ${copy.countWord}` : copy.label}
            >
                <Icon className="size-4" aria-hidden="true" />
                {count > 0 && (
                    <span
                        className="absolute top-0.5 right-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-aq-accent px-0.5 text-xs font-semibold text-aq-void"
                        aria-hidden="true"
                    >
                        {count > 9 ? '9+' : count}
                    </span>
                )}
            </PopoverTrigger>
            {/* The trigger sits at the right edge of the header, so a centred
                panel hangs past it and the collision guard pushes it back in —
                which reads as a panel detached from its bell and floating to
                the right. Align the panel's end edge with the trigger's end
                edge instead; the 320px body then opens inward over the page. */}
            <PopoverContent align="end" className="w-[min(20rem,calc(100vw-2rem))] p-0">
                <div className="flex items-center justify-between gap-3 px-3 pt-3 pb-2">
                    <PopoverTitle className="text-sm font-semibold text-surface-900 dark:text-surface-0">
                        {copy.label}
                    </PopoverTitle>
                    {count > 0 && (
                        <span className="text-xs text-surface-500 dark:text-surface-300">
                            {count}
                        </span>
                    )}
                </div>
                {items.length > 0 ? (
                    <ul className="max-h-80 overflow-y-auto px-2 pb-2">
                        {items.map((item) => {
                            /*
                             * One body for both row shapes. The destination is
                             * the only difference, and duplicating 25 lines of
                             * markup to change the wrapper is how the two drift.
                             */
                            const body = (
                                <>
                                    <span
                                        className={cn(
                                            'mt-1.5 size-1.5 shrink-0 rounded-full',
                                            item.unread
                                                ? 'bg-aq-accent'
                                                : 'bg-surface-300 dark:bg-surface-600',
                                        )}
                                        aria-hidden="true"
                                    />
                                    <span className="min-w-0">
                                        <span className="block truncate text-sm font-medium text-surface-900 dark:text-surface-0">
                                            {item.title}
                                        </span>
                                        {item.body && (
                                            <span className="mt-0.5 block text-xs leading-relaxed text-surface-500 dark:text-surface-300">
                                                {item.body}
                                            </span>
                                        )}
                                        <span className="mt-1 block text-xs text-surface-500 dark:text-surface-300">
                                            {item.time}
                                        </span>
                                    </span>
                                </>
                            );

                            return (
                                <li key={item.id}>
                                    {item.href ? (
                                        <Link
                                            href={item.href}
                                            onClick={() => setOpen(false)}
                                            className="flex cursor-pointer gap-3 rounded-lg px-2 py-2 transition-colors duration-150 hover:bg-surface-100 motion-reduce:transition-none dark:hover:bg-surface-800"
                                        >
                                            {body}
                                        </Link>
                                    ) : (
                                        /*
                                         * No destination means no action, so
                                         * this row is not interactive: a
                                         * clickable div is unreachable by
                                         * keyboard and taps into nothing.
                                         */
                                        <div className="flex gap-3 rounded-lg px-2 py-2">
                                            {body}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                ) : (
                    <div className="mx-2 mb-2 rounded-lg border border-dashed border-surface-300 px-4 py-6 text-center dark:border-surface-700">
                        <span className="mx-auto grid size-9 place-items-center rounded-full bg-surface-100 text-surface-500 dark:bg-surface-800 dark:text-surface-300">
                            <Icon className="size-3.5" aria-hidden="true" />
                        </span>
                        <p className="mt-3 text-sm font-medium text-surface-900 dark:text-surface-0">
                            {copy.emptyTitle}
                        </p>
                        <p className="mt-1 text-xs leading-relaxed text-surface-500 dark:text-surface-300">
                            {copy.emptyBody}
                        </p>
                    </div>
                )}
                {footer && (
                    <div className="border-t border-aq-content-line p-2">
                        <Link
                            href={footer.href}
                            onClick={() => setOpen(false)}
                            className="block rounded-lg px-2 py-2 text-center text-sm font-medium text-surface-900 transition-colors duration-150 hover:bg-surface-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0 dark:hover:bg-surface-800"
                        >
                            {footer.label}
                        </Link>
                    </div>
                )}
            </PopoverContent>
        </Popover>
    );
}
