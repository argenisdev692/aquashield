/** Where this page sits: links up the tree, then the current page as text. */
import { Link } from '@inertiajs/react';
import { ChevronRight, Home } from 'lucide-react';

export default function Breadcrumb({
    trail,
}: {
    trail: ReadonlyArray<{ label: string; href?: string }>;
}) {
    return (
        <nav aria-label="Breadcrumb" className="mb-3">
            <ol className="flex flex-wrap items-center gap-1.5 text-sm text-surface-600 dark:text-surface-300">
                <li aria-hidden="true">
                    <Home className="size-4 text-aq-accent-deep dark:text-aq-accent" />
                </li>
                {trail.map((entry, index) => (
                    <li key={entry.label} className="flex items-center gap-1.5">
                        {index === 0 ? null : (
                            <ChevronRight className="size-3.5" aria-hidden="true" />
                        )}
                        {entry.href === undefined ? (
                            <span
                                aria-current="page"
                                className="font-medium text-surface-900 dark:text-surface-0"
                            >
                                {entry.label}
                            </span>
                        ) : (
                            <Link
                                href={entry.href}
                                className="rounded-sm transition-colors duration-150 hover:text-surface-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:hover:text-surface-0"
                            >
                                {entry.label}
                            </Link>
                        )}
                    </li>
                ))}
            </ol>
        </nav>
    );
}
