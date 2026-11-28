/**
 * Global Inertia visit state.
 *
 * A page visit is not a component-local fetch: `router.visit` owns the request,
 * so the page needs one shared flag to disable controls and show skeleton rows
 * while the next page/props are in flight. `useVisitPending` is that flag.
 *
 * The flag is an external store, not `useState` in an effect. Router events can
 * fire between render and commit; `useSyncExternalStore` reads the store after
 * commit and cannot miss a start/finish pair. One listener pair serves every
 * consumer instead of one pair per page.
 */
import { useSyncExternalStore } from 'react';
import { router } from '@inertiajs/react';

let pending = 0;
let bound = false;
const listeners = new Set<() => void>();
const pendingReloads = new Map<string, () => void>();

/** A list visit or background reload must not lock the table forever. */
export const VISIT_TIMEOUT_MS = 30_000;

/**
 * URL-owned table visits and background prop refreshes do not share a queue:
 * a refresh requested while a table visit is in flight must wait for it, so it
 * reloads the URL the visit is about to commit instead of the previous one.
 */
let tableVisits = 0;
const tableIdleCallbacks: (() => void)[] = [];

export const beginTableVisit = (): void => {
    tableVisits += 1;
};

export const endTableVisit = (): void => {
    tableVisits = Math.max(0, tableVisits - 1);

    if (tableVisits > 0) {
        return;
    }

    const callbacks = tableIdleCallbacks.splice(0);

    for (const callback of callbacks) {
        callback();
    }
};

export const whenTableIdle = (callback: () => void): void => {
    if (tableVisits === 0) {
        callback();

        return;
    }

    tableIdleCallbacks.push(callback);
};

type TableReloadOptions = {
    only?: string[];
    onFinish?: () => void;
};

const notify = (): void => {
    listeners.forEach((listener) => listener());
};

const setPending = (delta: 1 | -1): void => {
    pending = Math.max(0, pending + delta);

    if (pending === 0 || delta === 1) {
        notify();
    }
};

const currentReloadKey = (): string => window.location.pathname.replace(/\/+$/, '') || '/';

/** Cancel a background table refresh before a newer URL-owned visit starts. */
export const cancelPendingReload = (path: string = currentReloadKey()): void => {
    const key = path.replace(/\/+$/, '') || '/';
    const cancel = pendingReloads.get(key);

    if (cancel === undefined) {
        return;
    }

    pendingReloads.delete(key);
    cancel();
};

/**
 * Reload table props without letting an older response overwrite a newer URL.
 * A refresh requested during a URL-owned table visit waits for that visit; the
 * reload then targets the committed URL, not the one the user just left.
 */
export const reloadCurrentPage = (options: TableReloadOptions = {}): void => {
    const key = currentReloadKey();

    whenTableIdle(() => {
        // A queued refresh belongs to the list that requested it. If the user
        // has moved on, do not load table props into the new page.
        if (currentReloadKey() !== key) {
            return;
        }

        cancelPendingReload(key);

        let active = true;
        let cancelToken: (() => void) | null = null;
        let watchdog: number | null = null;

        const clearWatchdog = (): void => {
            if (watchdog !== null) {
                window.clearTimeout(watchdog);
                watchdog = null;
            }
        };

        const cancel = (): void => {
            if (!active) {
                return;
            }

            active = false;
            clearWatchdog();
            cancelToken?.();
        };

        pendingReloads.set(key, cancel);

        router.reload({
            ...(options.only === undefined ? {} : { only: options.only }),
            onCancelToken: (token) => {
                if (!active) {
                    token.cancel();

                    return;
                }

                cancelToken = token.cancel;
                watchdog = window.setTimeout(cancel, VISIT_TIMEOUT_MS);
            },
            onFinish: () => {
                active = false;
                clearWatchdog();

                if (pendingReloads.get(key) === cancel) {
                    pendingReloads.delete(key);
                }

                options.onFinish?.();
            },
        });
    });
};

const subscribe = (listener: () => void): (() => void) => {
    listeners.add(listener);

    /*
     * Bind once for the life of the app. Tearing the router listeners down
     * when the last consumer unmounts would let a visit finish while nothing
     * is listening and leave `pending` stuck at `true`.
     */
    if (!bound) {
        bound = true;
        router.on('start', () => setPending(1));
        router.on('finish', () => setPending(-1));
    }

    return () => {
        listeners.delete(listener);
    };
};

const getSnapshot = (): boolean => pending > 0;
const getServerSnapshot = (): boolean => false;

export function useVisitPending(): boolean {
    return useSyncExternalStore(subscribe, getSnapshot, getServerSnapshot);
}
