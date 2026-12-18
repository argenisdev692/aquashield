// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, renderHook } from '@testing-library/react';

type ChangeListener = (event: Event) => void;

const COLLAPSED_KEY = 'aq:nav:collapsed';

/**
 * `lib/theme.ts` keeps its stores at module scope and reads storage when it is
 * first imported, so every test imports a fresh copy after seeding storage.
 */
async function loadSidebar() {
    vi.resetModules();

    return (await import('./theme')).useSidebar;
}

function stubViewport(initial: boolean) {
    const listeners = new Set<ChangeListener>();
    let matches = initial;

    vi.stubGlobal(
        'matchMedia',
        vi.fn<(query: string) => unknown>(() => ({
            get matches() {
                return matches;
            },
            addEventListener: (_type: string, listener: ChangeListener) => {
                listeners.add(listener);
            },
            removeEventListener: (_type: string, listener: ChangeListener) => {
                listeners.delete(listener);
            },
        })),
    );

    return {
        resize(next: boolean) {
            matches = next;
            listeners.forEach((listener) => listener(new Event('change')));
        },
        listenerCount: () => listeners.size,
    };
}

describe('useSidebar', () => {
    beforeEach(() => {
        window.localStorage.clear();
    });

    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
    });

    it('reads the persisted rail state and the real viewport on the first render', async () => {
        window.localStorage.setItem(COLLAPSED_KEY, 'true');
        stubViewport(true);
        const useSidebar = await loadSidebar();

        const { result } = renderHook(() => useSidebar());

        expect(result.current.collapsed).toBe(true);
        expect(result.current.isDesktop).toBe(true);
    });

    it('persists the choice when the setter runs, not on mount', async () => {
        stubViewport(true);
        const useSidebar = await loadSidebar();

        const { result } = renderHook(() => useSidebar());

        expect(window.localStorage.getItem(COLLAPSED_KEY)).toBeNull();

        act(() => result.current.toggleCollapsed());

        expect(result.current.collapsed).toBe(true);
        expect(window.localStorage.getItem(COLLAPSED_KEY)).toBe('true');

        act(() => result.current.setCollapsed(false));

        expect(result.current.collapsed).toBe(false);
        expect(window.localStorage.getItem(COLLAPSED_KEY)).toBe('false');
    });

    it('follows a change made in another tab', async () => {
        stubViewport(true);
        const useSidebar = await loadSidebar();

        const { result } = renderHook(() => useSidebar());

        act(() => {
            window.dispatchEvent(
                new StorageEvent('storage', { key: COLLAPSED_KEY, newValue: 'true' }),
            );
        });

        expect(result.current.collapsed).toBe(true);

        act(() => {
            window.dispatchEvent(new StorageEvent('storage', { key: 'unrelated', newValue: 'x' }));
        });

        expect(result.current.collapsed).toBe(true);
    });

    it('tracks the desktop breakpoint and releases its listeners on unmount', async () => {
        const viewport = stubViewport(false);
        const useSidebar = await loadSidebar();

        const { result, unmount } = renderHook(() => useSidebar());

        expect(result.current.isDesktop).toBe(false);

        act(() => viewport.resize(true));

        expect(result.current.isDesktop).toBe(true);

        unmount();

        expect(viewport.listenerCount()).toBe(0);
    });
});

describe('the default colour mode', () => {
    afterEach(() => {
        cleanup();
        localStorage.clear();
    });

    it('is light when nothing is stored, and keeps a stored dark choice', async () => {
        localStorage.clear();
        vi.resetModules();
        const fresh = renderHook((await import('./theme')).useTheme);

        expect(fresh.result.current.isDark).toBe(false);
        cleanup();

        localStorage.setItem('app:theme', 'dark');
        vi.resetModules();
        const returning = renderHook((await import('./theme')).useTheme);

        expect(returning.result.current.isDark).toBe(true);
    });
});
