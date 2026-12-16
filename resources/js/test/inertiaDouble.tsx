/**
 * A stand-in for `@inertiajs/react` in screen tests: a form that holds its
 * values, links that stay anchors, and one spy that receives every visit, so a
 * test can answer it the way the server would.
 *
 *     vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));
 */
import { useState, type ComponentProps } from 'react';
import { vi } from 'vitest';

export interface VisitOptions {
    onStart?: () => void;
    onError?: () => void;
    onHttpException?: (response: { status: number }) => false;
}

export const pageProps: Record<string, unknown> = {};

export const submitted = vi.fn<(url: string, data: unknown, options?: VisitOptions) => void>();

export const useForm = <T extends Record<string, unknown>>(initial: T) => {
    const [data, setValues] = useState(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const send = (url: string, options?: VisitOptions): void => submitted(url, data, options);

    return {
        data,
        errors,
        processing: false,
        isDirty: false,
        setData: (key: keyof T | ((current: T) => T), value?: unknown) =>
            setValues((current) =>
                typeof key === 'function' ? key(current) : { ...current, [key]: value },
            ),
        setError: (key: string, message: string) =>
            setErrors((current) => ({ ...current, [key]: message })),
        clearErrors: () => setErrors((current) => (Object.keys(current).length ? {} : current)),
        reset: () => undefined,
        setDefaults: () => undefined,
        transform: () => undefined,
        post: send,
        put: send,
    };
};

export const usePage = () => ({ props: pageProps, url: window.location.pathname });

export const useHttp = () => ({ processing: false, post: vi.fn<() => void>() });

export const Head = () => null;

export const Link = ({ children, ...anchor }: ComponentProps<'a'>) => <a {...anchor}>{children}</a>;

export const router = {
    post: (url: string, data?: unknown, options?: VisitOptions): void =>
        submitted(url, data, options),
    visit: vi.fn<() => void>(),
    reload: vi.fn<(options?: { only?: string[] }) => void>(),
    on: () => () => undefined,
    clearHistory: vi.fn<() => void>(),
};
