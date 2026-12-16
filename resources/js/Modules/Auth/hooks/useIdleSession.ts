import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { useLogout } from '@/lib/auth';
import { xsrfToken } from '@/lib/http';

/**
 * Client half of the idle-session policy.
 *
 * The hook owns three things the page must not: the activity clock, the
 * heartbeat that keeps the server's `auth.last_activity_at` in sync while the
 * user is genuinely active, and the countdown that ends in a real logout.
 *
 * Moving the mouse while the dialog is open is NOT consent — the dialog
 * deliberately ignores activity until the user clicks "Keep me signed in", so
 * an abandoned tab always signs out after the grace period.
 *
 * The server has one session per browser, so the clock is shared too: each tab
 * publishes the time of its latest interaction in `localStorage`, and a tab
 * nobody is touching never signs out someone who is working in another one.
 *
 * The interval and window listeners are registered once. `tick` is an Effect
 * Event, so the timer reads the latest grace/heartbeat/logout values without
 * putting them in the effect dependency list.
 */

export interface IdleSession {
    visible: boolean;
    remainingSeconds: number;
    keeping: boolean;
    /** A failed "keep working" attempt; the dialog stays open so it can be retried. */
    keepError: string | null;
    keepSession: () => Promise<void>;
    logout: () => void;
}

const ACTIVITY_EVENTS = ['pointerdown', 'keydown', 'touchstart', 'scroll'] as const;
const TICK_MS = 1_000;
const HEARTBEAT_MS = 60_000;
/* A timestamp and nothing else. */
const SHARED_ACTIVITY_KEY = 'app:last-activity';
const PUBLISH_MS = 1_000;

/* Storage can be blocked or full. The tab then falls back to its own clock. */
const publishActivity = (at: number): void => {
    try {
        window.localStorage.setItem(SHARED_ACTIVITY_KEY, String(at));
    } catch {
        // Nothing to do: the other tabs simply do not hear about this one.
    }
};

/* A time in the future is a tampered or skewed value and is ignored. */
const sharedActivity = (now: number): number => {
    try {
        const stored = Number(window.localStorage.getItem(SHARED_ACTIVITY_KEY));

        return Number.isFinite(stored) && stored <= now ? stored : 0;
    } catch {
        return 0;
    }
};

export function useIdleSession(
    warnAfterSeconds: number,
    graceSeconds: number,
    keepAliveEndpoint: string,
    logoutEndpoint: string,
): IdleSession {
    const [visible, setVisible] = useState(false);
    const [remainingSeconds, setRemainingSeconds] = useState(graceSeconds);
    const [keeping, setKeeping] = useState(false);
    const [keepError, setKeepError] = useState<string | null>(null);

    const visibleRef = useRef(false);
    /*
     * Initialised in the mount effect, not here: `Date.now()` during render is
     * an impure call (React Compiler skips a component that reads the clock
     * while rendering), and the clock only has to be correct before the first
     * one-second tick.
     */
    const lastActivityRef = useRef(0);
    const lastHeartbeatRef = useRef(0);
    /* The latest interaction the server has been told about. */
    const syncedActivityRef = useRef(0);
    const publishedAtRef = useRef(0);
    const deadlineRef = useRef(0);
    const warnedAtRef = useRef(0);
    const keepingRef = useRef(false);
    const logoutStartedRef = useRef(false);
    const performLogout = useLogout(logoutEndpoint);

    const post = async (url: string): Promise<void> => {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            // A hung keep-alive must not leave the dialog "keeping" forever.
            signal: AbortSignal.timeout(10_000),
        });

        if (response.status === 401 || response.status === 419) {
            // The server already invalidated the session (or the CSRF token
            // rotated). A hard visit is the only clean recovery.
            window.location.assign('/login');

            throw new Error('Your session expired.');
        }

        /*
         * Every other non-2xx is a real failure. Returning normally here made
         * a 5xx look like a successful keep-alive: the dialog closed and the
         * local clock restarted while the server deadline stayed put.
         */
        if (!response.ok) {
            throw new Error('The keep-alive request was rejected.');
        }
    };

    const heartbeat = async (): Promise<void> => {
        const activity = lastActivityRef.current;
        lastHeartbeatRef.current = Date.now();

        try {
            await post(keepAliveEndpoint);
            syncedActivityRef.current = activity;
        } catch {
            // A transient network failure is not a reason to sign out; the
            // activity stays unreported, so the next interval retries it.
        }
    };

    const logout = (): void => {
        if (logoutStartedRef.current) {
            return;
        }

        logoutStartedRef.current = true;
        performLogout();
    };

    const dismiss = (activityAt: number): void => {
        lastActivityRef.current = activityAt;
        syncedActivityRef.current = activityAt;
        deadlineRef.current = 0;
        setRemainingSeconds(graceSeconds);
        setKeepError(null);
        setVisible(false);
        visibleRef.current = false;
    };

    const keepSession = async (): Promise<void> => {
        const clickedAt = Date.now();
        keepingRef.current = true;
        setKeeping(true);
        setKeepError(null);
        /*
         * The click is consent, so the other tabs hear it at once instead of
         * signing out while the request travels. Moving `warnedAt` stops this
         * tab from reading its own message as activity elsewhere.
         */
        warnedAtRef.current = clickedAt;
        publishActivity(clickedAt);

        try {
            await post(keepAliveEndpoint);
            lastHeartbeatRef.current = Date.now();
            dismiss(lastHeartbeatRef.current);
        } catch {
            /*
             * Keep the dialog open and re-arm the grace window. Closing it on
             * failure told the user the session was extended, then signed them
             * out on the next request.
             */
            deadlineRef.current = Date.now() + graceSeconds * 1_000;
            setRemainingSeconds(graceSeconds);
            setKeepError(
                'The session could not be kept alive. Check your connection and try again.',
            );
        } finally {
            keepingRef.current = false;
            setKeeping(false);
        }
    };

    const tick = useEffectEvent((): void => {
        // The countdown waits for an answer the user has already asked for.
        if (logoutStartedRef.current || keepingRef.current) {
            return;
        }

        const now = Date.now();
        const elsewhere = sharedActivity(now);

        if (visibleRef.current) {
            // Work in another tab is work in this session. Activity in this
            // tab still is not consent while its warning is open.
            if (elsewhere > warnedAtRef.current) {
                dismiss(elsewhere);

                return;
            }

            const remaining = Math.max(0, Math.ceil((deadlineRef.current - now) / 1_000));
            setRemainingSeconds(remaining);

            if (remaining === 0) {
                logout();
            }

            return;
        }

        const lastSeen = Math.max(lastActivityRef.current, elsewhere);

        if (Math.floor((now - lastSeen) / 1_000) >= warnAfterSeconds) {
            visibleRef.current = true;
            warnedAtRef.current = now;
            deadlineRef.current = now + graceSeconds * 1_000;
            setVisible(true);
            setRemainingSeconds(graceSeconds);

            /*
             * Do NOT heartbeat here. EnforceIdleSession writes
             * `auth.last_activity_at` on every authenticated request, so a
             * warning-time ping would restart the server window without the
             * user's consent. Only the explicit "Keep working" click may
             * extend the session.
             */

            return;
        }

        /*
         * Report only activity the server has not heard of. A heartbeat on a
         * timer alone would stretch the server window long past the last thing
         * the user did.
         */
        if (
            lastActivityRef.current > syncedActivityRef.current &&
            now - lastHeartbeatRef.current >= HEARTBEAT_MS
        ) {
            void heartbeat();
        }
    });

    useEffect(() => {
        const mountedAt = Date.now();
        lastActivityRef.current = mountedAt;
        lastHeartbeatRef.current = mountedAt;
        syncedActivityRef.current = mountedAt;

        // A page loaded in front of the user is activity; one a background tab
        // loaded by itself must not speak for the other tabs.
        if (document.visibilityState === 'visible') {
            publishActivity(mountedAt);
        }

        const handleActivity = (): void => {
            // Activity while the warning is visible is not consent; only the
            // explicit "Keep me signed in" button resets the deadline.
            if (visibleRef.current) {
                return;
            }

            const now = Date.now();
            lastActivityRef.current = now;

            // `scroll` fires many times a second; the other tabs need only one.
            if (now - publishedAtRef.current >= PUBLISH_MS) {
                publishedAtRef.current = now;
                publishActivity(now);
            }
        };

        for (const event of ACTIVITY_EVENTS) {
            window.addEventListener(event, handleActivity, { passive: true });
        }

        const interval = window.setInterval(tick, TICK_MS);

        return () => {
            for (const event of ACTIVITY_EVENTS) {
                window.removeEventListener(event, handleActivity);
            }

            window.clearInterval(interval);
        };
    }, []);

    return { visible, remainingSeconds, keeping, keepError, keepSession, logout };
}
