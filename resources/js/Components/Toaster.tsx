/**
 * The one toast region, top right (Base UI Toast). Mounted once, at the app
 * root. Add to it through `toasts`; do not add a second provider.
 */
import { Toast } from '@base-ui/react/toast';
import { CircleCheck, CircleX, X } from 'lucide-react';

export const toasts = Toast.createToastManager();

const TOAST_MS = 5_000;

function ToastList() {
    const { toasts: items } = Toast.useToastManager();

    return items.map((toast) => (
        <Toast.Root
            key={toast.id}
            toast={toast}
            swipeDirection="right"
            className="pointer-events-auto rounded-lg border border-aq-content-line bg-aq-card text-sm text-surface-900 shadow-lg transition-opacity duration-150 data-ending-style:opacity-0 data-limited:hidden data-starting-style:opacity-0 motion-reduce:transition-none dark:text-surface-0"
        >
            <Toast.Content className="flex items-start gap-3 px-4 py-3">
                {toast.type === 'error' ? (
                    <CircleX
                        className="mt-0.5 size-4 shrink-0 text-aq-danger-strong"
                        aria-hidden="true"
                    />
                ) : (
                    <CircleCheck
                        className="mt-0.5 size-4 shrink-0 text-aq-success-strong"
                        aria-hidden="true"
                    />
                )}
                <Toast.Title className="min-w-0 flex-1 text-sm font-medium" />
                <Toast.Close
                    aria-label="Dismiss message"
                    className="grid size-6 shrink-0 place-items-center rounded-md opacity-70 transition-opacity duration-150 hover:opacity-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                >
                    <X className="size-3.5" aria-hidden="true" />
                </Toast.Close>
            </Toast.Content>
        </Toast.Root>
    ));
}

export default function Toaster() {
    return (
        <Toast.Provider toastManager={toasts} timeout={TOAST_MS}>
            <Toast.Portal>
                <Toast.Viewport className="pointer-events-none fixed top-4 right-4 z-70 flex w-[min(22rem,calc(100vw-2rem))] flex-col gap-2">
                    <ToastList />
                </Toast.Viewport>
            </Toast.Portal>
        </Toast.Provider>
    );
}
