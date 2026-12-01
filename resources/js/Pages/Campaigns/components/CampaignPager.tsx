import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { buttonVariants } from '@/Components/ui/button';

type CampaignPagerProps = {
    currentPage: number;
    lastPage: number;
    total: number;
    previousUrl: string | null;
    nextUrl: string | null;
};

const navButtonClass = buttonVariants({ variant: 'outline', size: 'sm' });

/**
 * Server pagination for the campaign gallery. The URLs come from the
 * LengthAwarePaginator, so any query string the server used survives the page
 * change; the page itself never slices the rows it received.
 *
 * The available directions are real links (navigation semantics), not buttons
 * composed through Base UI's `render` prop, which exposes `role="button"` on
 * the anchor. The unavailable direction is a disabled button.
 */
export default function CampaignPager({
    currentPage,
    lastPage,
    total,
    previousUrl,
    nextUrl,
}: CampaignPagerProps) {
    return (
        <nav
            aria-label="Campaign pages"
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-surface-600 dark:text-surface-300">
                Page {currentPage} of {lastPage} · {total} {total === 1 ? 'campaign' : 'campaigns'}
            </p>

            <div className="flex gap-2">
                {previousUrl === null ? (
                    <button
                        type="button"
                        disabled
                        className={navButtonClass}
                        aria-label="Previous page"
                    >
                        <ChevronLeft aria-hidden="true" className="size-3.5" />
                        Previous
                    </button>
                ) : (
                    <Link
                        href={previousUrl}
                        preserveScroll
                        className={navButtonClass}
                        aria-label="Previous page"
                    >
                        <ChevronLeft aria-hidden="true" className="size-3.5" />
                        Previous
                    </Link>
                )}

                {nextUrl === null ? (
                    <button
                        type="button"
                        disabled
                        className={navButtonClass}
                        aria-label="Next page"
                    >
                        Next
                        <ChevronRight aria-hidden="true" className="size-3.5" />
                    </button>
                ) : (
                    <Link
                        href={nextUrl}
                        preserveScroll
                        className={navButtonClass}
                        aria-label="Next page"
                    >
                        Next
                        <ChevronRight aria-hidden="true" className="size-3.5" />
                    </Link>
                )}
            </div>
        </nav>
    );
}
