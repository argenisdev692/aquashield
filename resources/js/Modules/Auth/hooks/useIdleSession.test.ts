// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, renderHook } from '@testing-library/react';

/**
 * The idle clock is a security control: the warning must appear on time, the
 * grace countdown must end in a real logout, and moving the mouse over the
 * dialog must NOT count as consent — otherwise an abandoned tab keeps a
 * session alive forever.
 */
const { performLogout } = vi.hoisted(() => ({ performLogout: vi.fn<() => void>() }));

vi.mock('@/lib/auth', () => ({
    useLogout: () => performLogout,
}));

vi.mock('@/lib/http', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@/lib/http')>();

    return { ...actual, xsrfToken: () => 'test-token' };
});

import { useIdleSession } from './useIdleSession';

const fetchMock = vi.fn<() => Promise<{ status: number; ok: boolean }>>(() =>
    Promise.resolve({ status: 204, ok: true }),
);

const mount = () => renderHook(() => useIdleSession(3, 2, '/auth/keep-alive', '/logout'));

beforeEach(() => {
    vi.useFakeTimers();
    performLogout.mockReset();
    fetchMock.mockClear();
    window.localStorage.clear();
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe('useIdleSession', () => {
    it('stays hidden while the user is inside the warn window', () => {
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(2_000);
        });

        expect(result.current.visible).toBe(false);
        expect(performLogout).not.toHaveBeenCalled();
    });

    it('warns at the threshold and counts the grace period down', () => {
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(3_000);
        });

        expect(result.current.visible).toBe(true);
        expect(result.current.remainingSeconds).toBe(2);

        act(() => {
            vi.advanceTimersByTime(1_000);
        });

        expect(result.current.remainingSeconds).toBe(1);
    });

    it('ignores activity while the dialog is open', () => {
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(3_000);
        });

        act(() => {
            window.dispatchEvent(new Event('pointerdown'));
            window.dispatchEvent(new KeyboardEvent('keydown', { key: 'a' }));
        });

        act(() => {
            vi.advanceTimersByTime(2_000);
        });

        expect(performLogout).toHaveBeenCalledTimes(1);
        // The timer keeps counting after logout; the guard makes it a no-op.
        expect(result.current.visible).toBe(true);
    });

    it('logs out exactly once when the grace period expires', () => {
        mount();

        act(() => {
            vi.advanceTimersByTime(3_000);
        });

        act(() => {
            vi.advanceTimersByTime(2_000);
        });

        expect(performLogout).toHaveBeenCalledTimes(1);

        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(performLogout).toHaveBeenCalledTimes(1);
    });

    it('keeps the session alive on demand and hides the warning', async () => {
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(3_000);
        });

        await act(async () => {
            await result.current.keepSession();
        });

        expect(fetchMock).toHaveBeenCalledWith('/auth/keep-alive', expect.anything());
        expect(result.current.visible).toBe(false);
        expect(performLogout).not.toHaveBeenCalled();
    });

    it('keeps the warning open when the keep-alive request fails', async () => {
        fetchMock.mockResolvedValueOnce({ status: 500, ok: false });

        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(3_000);
        });

        await act(async () => {
            await result.current.keepSession();
        });

        expect(result.current.visible).toBe(true);
        expect(result.current.keepError).not.toBeNull();
        expect(result.current.remainingSeconds).toBe(2);
        expect(performLogout).not.toHaveBeenCalled();
    });

    it('resets the activity clock on a real interaction before the warning', () => {
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(2_000);
            window.dispatchEvent(new Event('pointerdown'));
        });

        act(() => {
            vi.advanceTimersByTime(2_000);
        });

        // 4s total, but only 2s since the interaction.
        expect(result.current.visible).toBe(false);
    });

    it('does not let the countdown sign out while a keep-alive is in flight', async () => {
        let answer: (response: { status: number; ok: boolean }) => void = () => undefined;
        fetchMock.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    answer = resolve;
                }),
        );
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(3_000);
        });

        let kept: Promise<void> = Promise.resolve();
        act(() => {
            kept = result.current.keepSession();
        });

        act(() => {
            vi.advanceTimersByTime(10_000);
        });

        expect(performLogout).not.toHaveBeenCalled();

        await act(async () => {
            answer({ status: 204, ok: true });
            await kept;
        });

        expect(result.current.visible).toBe(false);
    });
});

describe('useIdleSession across tabs', () => {
    const actInAnotherTab = (): void => {
        window.localStorage.setItem('app:last-activity', String(Date.now()));
    };

    it('does not warn a tab while another tab is being used', () => {
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(2_000);
            actInAnotherTab();
            vi.advanceTimersByTime(2_000);
        });

        expect(result.current.visible).toBe(false);
    });

    it('withdraws an open warning when the user carries on in another tab', () => {
        const { result } = mount();

        act(() => {
            vi.advanceTimersByTime(3_000);
        });

        expect(result.current.visible).toBe(true);

        act(() => {
            vi.advanceTimersByTime(500);
            actInAnotherTab();
            vi.advanceTimersByTime(1_500);
        });

        expect(result.current.visible).toBe(false);
        expect(performLogout).not.toHaveBeenCalled();
    });

    it('publishes real interaction for the other tabs', () => {
        mount();

        act(() => {
            vi.advanceTimersByTime(2_000);
            window.dispatchEvent(new Event('pointerdown'));
        });

        expect(window.localStorage.getItem('app:last-activity')).toBe(String(Date.now()));
    });
});

describe('useIdleSession heartbeat', () => {
    const mountLong = () =>
        renderHook(() => useIdleSession(300, 60, '/auth/keep-alive', '/logout'));

    const idleFor = async (milliseconds: number): Promise<void> => {
        await act(async () => {
            await vi.advanceTimersByTimeAsync(milliseconds);
        });
    };

    const type = (): void => {
        act(() => {
            window.dispatchEvent(new Event('keydown'));
        });
    };

    it('stays silent when nothing has happened since the page loaded', async () => {
        mountLong();

        await idleFor(240_000);

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it('reports each burst of activity once', async () => {
        mountLong();

        await idleFor(10_000);
        type();
        await idleFor(230_000);

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('retries a heartbeat the server did not accept', async () => {
        fetchMock.mockResolvedValueOnce({ status: 500, ok: false });
        mountLong();

        await idleFor(10_000);
        type();
        await idleFor(200_000);

        expect(fetchMock).toHaveBeenCalledTimes(2);
    });
});
