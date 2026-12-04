import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';
import ConnectionNotice from '@/Components/ConnectionNotice';
import ErrorBoundary from '@/Components/ErrorBoundary';
import RouteAnnouncer from '@/Components/RouteAnnouncer';
import Toaster from '@/Components/Toaster';
import { Button } from '@/Components/ui/button';
import { installClientErrorReporting } from '@/lib/client-log';
import { getCspNonce } from '@/lib/csp';
import { pageTitle } from '@/lib/page-title';
import { queryRetryDelay, shouldRetryQuery } from '@/lib/query-retry';

/**
 * One cache for the whole app. The per-module hooks still declare their own
 * `staleTime`/`gcTime`; these defaults stop an unconfigured query from
 * refetching on every mount and keep a page's cache alive across a visit.
 * Mutations keep TanStack's zero retries: replaying a write duplicates it.
 */
const queryClient = new QueryClient({
    defaultOptions: {
        queries: {
            staleTime: 30_000,
            gcTime: 300_000,
            retry: shouldRetryQuery,
            retryDelay: queryRetryDelay,
        },
    },
});

installClientErrorReporting();

type InertiaPageModule = { default: ComponentType };

const cspNonce = getCspNonce();

function AppErrorFallback({ reset }: { reset: () => void }) {
    return (
        <main className="grid min-h-dvh place-items-center bg-surface-50 px-4 py-10 dark:bg-surface-950">
            <div
                role="alert"
                className="w-full max-w-md rounded-xl border border-aq-shell-line bg-surface-0 p-6 shadow-sm dark:bg-surface-900"
            >
                <h1 className="text-lg font-semibold tracking-tight text-surface-900 dark:text-surface-0">
                    Something went wrong
                </h1>
                <p className="mt-2 text-sm text-surface-600 dark:text-surface-300">
                    The page could not be rendered. Your data was not changed.
                </p>
                <div className="mt-5 flex flex-wrap gap-2">
                    <Button type="button" onClick={() => window.location.reload()}>
                        Reload page
                    </Button>
                    <Button type="button" variant="outline" onClick={reset}>
                        Try again
                    </Button>
                </div>
            </div>
        </main>
    );
}

// react-remove-scroll (used by Base UI dialogs/popovers) reads this
// webpack-style global when it injects its scroll-lock styles. Without it the
// injected `<style>` has no nonce and the CSP blocks it.
if (cspNonce) {
    (globalThis as typeof globalThis & { __webpack_nonce__?: string }).__webpack_nonce__ = cspNonce;
}

createInertiaApp({
    nonce: cspNonce,
    title: pageTitle,
    resolve: (name) => {
        // Test modules live beside pages for Vitest, but they are not Inertia
        // entry points and must never become production chunks.
        const pages = import.meta.glob<InertiaPageModule>([
            './Pages/**/*.tsx',
            '!./Pages/**/*.test.tsx',
        ]);
        const pagePath = `./Pages/${name}.tsx`;
        const pageImport = pages[pagePath];

        if (!pageImport) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return pageImport().then((module) => module.default);
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <QueryClientProvider client={queryClient}>
                <ConnectionNotice />
                <RouteAnnouncer />
                <Toaster />
                <ErrorBoundary fallback={({ reset }) => <AppErrorFallback reset={reset} />}>
                    <App {...props} />
                </ErrorBoundary>
            </QueryClientProvider>,
        );
    },
    progress: {
        color: 'var(--color-aq-accent)',
    },
});
