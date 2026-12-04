/** The unread count on a navigation row. Screen readers get the exact number. */
import { cn } from '@/lib/utils';

export default function NavCountBadge({ count, className }: { count: number; className?: string }) {
    return (
        <span
            className={cn(
                'grid h-5 min-w-5 shrink-0 place-items-center rounded-full bg-aq-accent px-1 text-xs font-semibold text-aq-void tabular-nums',
                className,
            )}
        >
            <span aria-hidden="true">{count > 99 ? '99+' : count}</span>
            <span className="sr-only">{count} unread</span>
        </span>
    );
}
