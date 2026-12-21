import { cn } from '@/lib/utils';

export interface TotalsRow {
    label: string;
    value: string;
    /** The figures people look for: the replacement cost and the net claim. */
    strong?: boolean;
}

export default function TotalsSummary({ rows }: { rows: readonly TotalsRow[] }) {
    return (
        <dl className="flex w-full flex-col gap-1.5 text-sm sm:max-w-sm sm:self-end">
            {rows.map((row) => (
                <div
                    key={row.label}
                    className={cn(
                        'flex justify-between gap-6',
                        row.strong && 'border-t border-aq-content-line pt-1.5 text-base font-bold',
                    )}
                >
                    <dt
                        className={
                            row.strong ? undefined : 'text-surface-600 dark:text-surface-300'
                        }
                    >
                        {row.label}
                    </dt>
                    <dd className="tabular-nums">{row.value}</dd>
                </div>
            ))}
        </dl>
    );
}
