/**
 * A tab strip whose selection lives in the URL hash, so a reload or a deep link
 * opens the same panel.
 */
import { useEffect, useEffectEvent, useState } from 'react';

export function useHashTab<T extends string>(fromHash: () => T) {
    const [tab, setTab] = useState<T>(fromHash);
    const syncFromHash = useEffectEvent(() => setTab(fromHash()));

    useEffect(() => {
        const onHashChange = (): void => syncFromHash();
        window.addEventListener('hashchange', onHashChange);

        return () => window.removeEventListener('hashchange', onHashChange);
    }, []);

    /** Select a tab and record it, without adding a history entry. */
    const selectTab = (next: T): void => {
        setTab(next);
        window.history.replaceState(
            window.history.state,
            '',
            `${window.location.pathname}${window.location.search}#${next}`,
        );
    };

    return { tab, setTab, selectTab };
}
