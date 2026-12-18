/**
 * Suspense plus an error boundary for the dashboard's lazy parts.
 *
 * A chunk can go missing after a deployment. Without a local boundary that
 * reaches the app-level one and replaces the whole dashboard. The only offer is
 * a reload: `React.lazy` keeps a rejected import, so a retry cannot succeed.
 */
import { Suspense, type ReactNode } from 'react';
import CrudDialog from '@/Components/DataTable/CrudDialog';
import ErrorBoundary from '@/Components/ErrorBoundary';
import { Button } from '@/Components/ui/button';

const reload = (): void => window.location.reload();

export function LazyPanel({ fallback, children }: { fallback: ReactNode; children: ReactNode }) {
    return (
        <ErrorBoundary
            fallback={() => (
                <div
                    role="alert"
                    className="flex flex-col items-center gap-3 rounded-xl border border-aq-content-line bg-aq-card px-4 py-10 text-center"
                >
                    <p className="text-sm font-medium text-surface-900 dark:text-surface-0">
                        This view could not be loaded.
                    </p>
                    <Button type="button" variant="outline" size="sm" onClick={reload}>
                        Reload page
                    </Button>
                </div>
            )}
        >
            <Suspense fallback={fallback}>{children}</Suspense>
        </ErrorBoundary>
    );
}

export function LazyDialog({ onClose, children }: { onClose: () => void; children: ReactNode }) {
    return (
        <ErrorBoundary
            fallback={() => (
                <CrudDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            onClose();
                        }
                    }}
                    title="This form could not be loaded"
                    confirmLabel="Reload page"
                    onConfirm={reload}
                >
                    <p className="text-sm text-surface-600 dark:text-surface-300">
                        Reload to get the latest version of the app.
                    </p>
                </CrudDialog>
            )}
        >
            <Suspense fallback={null}>{children}</Suspense>
        </ErrorBoundary>
    );
}
