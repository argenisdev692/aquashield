/**
 * The one colour-mode store for the app.
 * Reads/writes `app:theme` in localStorage and toggles `.dark` on <html>.
 */
import { useEffect, useSyncExternalStore } from 'react';

const STORAGE_KEY = 'app:theme';
const NAV_COLLAPSED_STORAGE_KEY = 'aq:nav:collapsed';

/*
 * Storage is a convenience, never a requirement. Safari private mode, ITP,
 * embedded webviews and a full quota can all throw on read or write; an
 * uncaught throw in a mount effect replaces the whole shell with the error
 * boundary, and at module scope it prevents the app from booting at all.
 */
const readStorage = (key: string): string | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
};

const writeStorage = (key: string, value: string): void => {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Persistence is optional; the in-memory store still works this session.
    }
};

type ThemeMode = 'light' | 'dark';

/**
 * Light is the default: no stored preference means light, matching the
 * first-paint script in `resources/views/app.blade.php`.
 */
const getInitialMode = (): ThemeMode => {
    if (typeof window === 'undefined') {
        return 'light';
    }

    const stored = readStorage(STORAGE_KEY);

    return stored === 'light' || stored === 'dark' ? stored : 'light';
};

let currentMode: ThemeMode = getInitialMode();
const listeners = new Set<() => void>();

const applyTheme = (mode: ThemeMode): void => {
    const root = document.documentElement;

    root.classList.toggle('dark', mode === 'dark');
    root.style.colorScheme = mode;

    /*
     * Only write when the persisted value actually differs. `useTheme` runs
     * this on every AppLayout mount, and an unconditional write clobbered a
     * newer choice made in another tab.
     */
    if (readStorage(STORAGE_KEY) !== mode) {
        writeStorage(STORAGE_KEY, mode);
    }

    const token = mode === 'dark' ? '--color-aq-void' : '--p-surface-50';
    const chrome = getComputedStyle(root).getPropertyValue(token).trim();

    if (chrome !== '') {
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', chrome);
    }
};

let storageBound = false;

/**
 * One cross-tab listener for the app. Storage events do not fire in the tab
 * that wrote the value, so this cannot loop with `applyTheme`.
 */
const bindStorage = (): void => {
    if (storageBound || typeof window === 'undefined') {
        return;
    }

    storageBound = true;

    window.addEventListener('storage', (event) => {
        if (event.key !== STORAGE_KEY || event.newValue === null) {
            return;
        }

        if (event.newValue !== 'light' && event.newValue !== 'dark') {
            return;
        }

        if (event.newValue === currentMode) {
            return;
        }

        currentMode = event.newValue;
        applyTheme(currentMode);
        listeners.forEach((listener) => listener());
    });
};

const subscribe = (listener: () => void): (() => void) => {
    bindStorage();
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
};

const getSnapshot = (): ThemeMode => currentMode;
const getServerSnapshot = (): ThemeMode => 'light';

/*
 * The writer lives at module scope, not inside `useTheme`.
 *
 * React Compiler treats a closure that reassigns a module variable as an
 * impure hook body and skips the component. Keeping the store mutation here
 * also gives `toggleTheme` a stable identity, so an effect or a memo can
 * depend on it without re-running on every render.
 */
const setMode = (next: ThemeMode): void => {
    currentMode = next;
    applyTheme(next);
    listeners.forEach((listener) => listener());
};

const toggleTheme = (): void => {
    setMode(currentMode === 'dark' ? 'light' : 'dark');
};

/**
 * The one colour-mode store for the app.
 *
 * A module-level snapshot + `useSyncExternalStore` means every consumer
 * (`AppLayout`, `ThemeToggle`, the command palette) reads and writes the same
 * value. A hook with its own `useState` would give each component a private
 * copy and let the header and the palette disagree after one toggle.
 */
export const useTheme = () => {
    const mode = useSyncExternalStore(subscribe, getSnapshot, getServerSnapshot);

    useEffect(() => {
        // The first-paint script already applied the class; sync the meta tag
        // and persist the resolved mode once the component tree is mounted.
        applyTheme(currentMode);
    }, []);

    return { isDark: mode === 'dark', toggleTheme };
};

/**
 * Sidebar chrome state — the collapsed rail flag. Persisted under the same key
 * the previous shell used (`aq:nav:collapsed`) so an existing preference
 * carries over, and mirrored nowhere else: `lib/theme.ts` is the single home
 * for sidebar persistence, per the frontend architecture layer table.
 */
const getInitialCollapsed = (): boolean => readStorage(NAV_COLLAPSED_STORAGE_KEY) === 'true';

/*
 * The collapsed flag is a module store for the same reason the theme and the
 * section overrides are: an external value (localStorage, and another tab's
 * `storage` event) read through `useSyncExternalStore` needs no mirror state and
 * no effect. The write happens in the setter, which runs in an event handler.
 */
let collapsedState: boolean = getInitialCollapsed();
const collapsedListeners = new Set<() => void>();

const subscribeCollapsed = (listener: () => void): (() => void) => {
    collapsedListeners.add(listener);

    // Keep the rail in sync when another tab collapses or expands it. Storage
    // events never fire in the tab that wrote the value, so this cannot loop.
    const onStorage = (event: StorageEvent): void => {
        if (event.key !== NAV_COLLAPSED_STORAGE_KEY) {
            return;
        }

        collapsedState = event.newValue === 'true';
        listener();
    };

    window.addEventListener('storage', onStorage);

    return () => {
        collapsedListeners.delete(listener);
        window.removeEventListener('storage', onStorage);
    };
};

const getCollapsedSnapshot = (): boolean => collapsedState;
const getCollapsedServerSnapshot = (): boolean => false;

const setCollapsed = (next: boolean): void => {
    if (collapsedState === next) {
        return;
    }

    collapsedState = next;
    writeStorage(NAV_COLLAPSED_STORAGE_KEY, String(next));
    collapsedListeners.forEach((listener) => listener());
};

const toggleCollapsed = (): void => setCollapsed(!collapsedState);

/*
 * The one breakpoint the shell switches on. Module-level functions give
 * `useSyncExternalStore` a stable `subscribe`, so a render never resubscribes,
 * and the first render already reads the real viewport instead of `false`.
 */
const DESKTOP_QUERY = '(min-width: 64rem)';

const subscribeDesktop = (listener: () => void): (() => void) => {
    const mediaQueryList = window.matchMedia(DESKTOP_QUERY);

    mediaQueryList.addEventListener('change', listener);

    return () => mediaQueryList.removeEventListener('change', listener);
};

const getDesktopSnapshot = (): boolean => window.matchMedia(DESKTOP_QUERY).matches;
const getDesktopServerSnapshot = (): boolean => false;

export interface SidebarState {
    collapsed: boolean;
    setCollapsed: (collapsed: boolean) => void;
    toggleCollapsed: () => void;
    /** Whether the viewport is at the desktop breakpoint (the rail renders). */
    isDesktop: boolean;
}

export const useSidebar = (): SidebarState => {
    const collapsed = useSyncExternalStore(
        subscribeCollapsed,
        getCollapsedSnapshot,
        getCollapsedServerSnapshot,
    );
    const isDesktop = useSyncExternalStore(
        subscribeDesktop,
        getDesktopSnapshot,
        getDesktopServerSnapshot,
    );

    return { collapsed, setCollapsed, toggleCollapsed, isDesktop };
};

/*
 * Every page renders its own layout, so the rail is rebuilt on each visit. The
 * offset is held here and handed back to the new scroller.
 */
let railScrollTop = 0;

/** Callback ref for the rail's scroll container. */
export const keepRailScroll = (node: HTMLElement | null): (() => void) | undefined => {
    if (node === null) {
        return undefined;
    }

    node.scrollTop = railScrollTop;

    const save = (): void => {
        railScrollTop = node.scrollTop;
    };

    node.addEventListener('scroll', save, { passive: true });

    return () => node.removeEventListener('scroll', save);
};

/**
 * Collapsible navigation sections — Workspace / Organization / System.
 *
 * Folded by default. A section opens while it owns the current route, and it
 * stays open only when the user leaves it open: this module store persists
 * those explicit choices (`true` open, `false` closed) under `aq:nav:sections`.
 * A section with no entry falls back to the active-route rule in `SidebarNav`,
 * so a new group ships folded and never looks pre-expanded.
 *
 * A module store rather than `useState` for the same reason the theme is one:
 * the desktop rail and the mobile drawer mount the same list, and two private
 * copies would disagree the moment the drawer opens after a rail toggle.
 */
const NAV_SECTIONS_STORAGE_KEY = 'aq:nav:sections';

export type SectionOverrides = Readonly<Record<string, boolean>>;

const NO_SECTION_OVERRIDES: SectionOverrides = {};

const readSectionOverrides = (): SectionOverrides => {
    if (typeof window === 'undefined') {
        return NO_SECTION_OVERRIDES;
    }

    try {
        const stored = localStorage.getItem(NAV_SECTIONS_STORAGE_KEY);

        if (stored === null) {
            return NO_SECTION_OVERRIDES;
        }

        const parsed: unknown = JSON.parse(stored);

        if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
            return NO_SECTION_OVERRIDES;
        }

        const overrides: Record<string, boolean> = {};

        for (const [label, value] of Object.entries(parsed)) {
            if (typeof value === 'boolean') {
                overrides[label] = value;
            }
        }

        return overrides;
    } catch {
        // A corrupt value or a storage-denied context must not blank the rail.
        return NO_SECTION_OVERRIDES;
    }
};

let sectionOverrides: SectionOverrides = readSectionOverrides();
const sectionListeners = new Set<() => void>();

const subscribeSections = (listener: () => void): (() => void) => {
    sectionListeners.add(listener);

    return () => {
        sectionListeners.delete(listener);
    };
};

const getSectionsSnapshot = (): SectionOverrides => sectionOverrides;
const getSectionsServerSnapshot = (): SectionOverrides => NO_SECTION_OVERRIDES;

const commitSections = (next: SectionOverrides): void => {
    sectionOverrides = next;
    writeStorage(NAV_SECTIONS_STORAGE_KEY, JSON.stringify(next));
    sectionListeners.forEach((listener) => listener());
};

/** Records the user's choice; the active-route default applies when absent. */
const setSectionOpen = (label: string, open: boolean): void => {
    if (sectionOverrides[label] === open) {
        return;
    }

    commitSections({ ...sectionOverrides, [label]: open });
};

export interface SidebarSectionsState {
    /** Explicit open/closed choices; a missing label uses the route default. */
    sectionOverrides: SectionOverrides;
    setSectionOpen: (label: string, open: boolean) => void;
}

export const useSidebarSections = (): SidebarSectionsState => {
    const sections = useSyncExternalStore(
        subscribeSections,
        getSectionsSnapshot,
        getSectionsServerSnapshot,
    );

    return { sectionOverrides: sections, setSectionOpen };
};
