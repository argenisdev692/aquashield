/**
 * A single-page visit replaces the screen without the browser telling anyone.
 * This announces the new page title and, when the visit left focus on
 * `<body>`, moves it to `#main` so keyboard and screen-reader users continue
 * from the new content.
 *
 * Only a path change counts: filtering or paging a table keeps focus where the
 * user is working.
 */
import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';

/** Lets `<Head>` write the title and the new layout mount before reading them. */
const SETTLE_MS = 100;

export default function RouteAnnouncer() {
    const [message, setMessage] = useState('');

    useEffect(() => {
        let path = window.location.pathname;
        let timer: number | null = null;

        const off = router.on('navigate', () => {
            if (window.location.pathname === path) {
                return;
            }

            path = window.location.pathname;

            if (timer !== null) {
                window.clearTimeout(timer);
            }

            timer = window.setTimeout(() => {
                setMessage(document.title);

                if (document.activeElement === document.body) {
                    document.getElementById('main')?.focus({ preventScroll: true });
                }
            }, SETTLE_MS);
        });

        return () => {
            off();

            if (timer !== null) {
                window.clearTimeout(timer);
            }
        };
    }, []);

    return (
        <p className="sr-only" role="status" aria-live="polite" aria-atomic="true">
            {message}
        </p>
    );
}
