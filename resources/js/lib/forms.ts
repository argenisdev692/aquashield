/**
 * useZodForm — React port of the Vue form engine.
 *
 * Inertia owns the request and the server-side error bag; Zod owns the client
 * contract. Built on @inertiajs/react's useForm and Zod validation.
 *
 * The contract:
 *   const { form, errors, submit, touch, clearError } = useZodForm({ initial, schema })
 *
 * - `errors` merges server errors (authoritative) with client errors.
 * - `touch(name)` runs on blur and validates that field only.
 * - `clearError(name)` runs on input, so an error disappears when the user acts.
 * - `submit(action)` validates everything, then runs the Inertia call.
 */
import { useEffect, useLayoutEffect, useRef, useState, type RefObject } from 'react';
import { useForm as useInertiaForm } from '@inertiajs/react';
import type { FormDataKeys, FormDataType } from '@inertiajs/core';
import type { ZodType } from 'zod';
import { HttpRequestError } from '@/lib/http';

export type FormValues = Record<string, unknown>;

export type FormErrorMap = Partial<Record<string, string>>;

export interface UseZodFormOptions<T extends FormDataType<T>> {
    initial: T;
    schema: ZodType<T>;
}

/**
 * Focus one control by its `name` attribute.
 *
 * `CSS.escape` keeps a dotted or bracketed field name (`user.email`,
 * `items[0]`) from breaking the selector. Shared by `FormErrorSummary`'s
 * per-field links and the overlay kit so there is one selector, not three.
 */
export function focusFieldByName(field: string): void {
    const escaped = CSS.escape(field);
    const selectTrigger = document.querySelector<HTMLElement>(`[data-field="${escaped}"]`);
    const control =
        selectTrigger ??
        document.querySelector<HTMLElement>(`[name="${escaped}"]`) ??
        document.querySelector<HTMLElement>(`[name^="${escaped}."]`);

    control?.focus();
}

const firstMessage = (raw: unknown): string | undefined => {
    if (typeof raw === 'string' && raw !== '') {
        return raw;
    }

    if (Array.isArray(raw)) {
        return raw.find((value): value is string => typeof value === 'string' && value !== '');
    }

    return undefined;
};

const isErrorBag = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

/**
 * One field-keyed map, the server's message first.
 *
 * Fortify validates profile, password and 2FA writes with named bags
 * (`updateProfileInformation`, `updatePassword`,
 * `confirmTwoFactorAuthentication`). Inertia shares those as
 * `{ bagName: { field: message } }`, while a default-bag 422 arrives as
 * `{ field: message }`. Both shapes are flattened so the field kit and the error
 * summary always receive a field-keyed map.
 */
function mergeErrors(server: object | undefined, client: FormErrorMap): FormErrorMap {
    const errors: FormErrorMap = {};

    for (const [key, raw] of Object.entries(server ?? {})) {
        const message = firstMessage(raw);

        if (message !== undefined) {
            errors[key] = message;
            continue;
        }

        if (!isErrorBag(raw)) {
            continue;
        }

        for (const [field, nestedRaw] of Object.entries(raw)) {
            const nestedMessage = firstMessage(nestedRaw);

            if (nestedMessage !== undefined && errors[field] === undefined) {
                errors[field] = nestedMessage;
            }
        }
    }

    for (const [key, value] of Object.entries(client)) {
        if (value !== undefined && errors[key] === undefined) {
            errors[key] = value;
        }
    }

    return errors;
}

export function useZodForm<T extends FormDataType<T>>(options: UseZodFormOptions<T>) {
    const { schema, initial } = options;

    /*
     * Inertia v3's `useForm` takes the values object as its FIRST argument
     * (`useForm(data)`), not an options bag. Passing `{ data, refreshOnError }`
     * made the form data `{ data: {...}, refreshOnError: true }`: every field
     * read back `undefined`, React warned about uncontrolled inputs, and Zod
     * reported "expected string, received undefined" for untouched fields.
     */
    const inertiaForm = useInertiaForm<T>(initial);
    /*
     * Taken off the form object, which is new on every render. Inertia keeps
     * these three stable, so the callbacks below are stable too and the React
     * Compiler can skip the fields that did not change.
     */
    const { setData, clearErrors: clearServerErrors, errors: serverErrors } = inertiaForm;
    // What blur validation reads: a dependency on the data would be new on every keystroke.
    const latestData = useRef(inertiaForm.data);
    useLayoutEffect(() => {
        latestData.current = inertiaForm.data;
    });

    const [clientErrors, setClientErrors] = useState<FormErrorMap>({});
    const [clientNestedErrors, setClientNestedErrors] = useState<FormErrorMap>({});
    /*
     * Increments on every `submit()` call. `FormErrorSummary` uses the counter
     * to focus itself only after a real submit, never after a blur validation
     * (which used to steal focus from the field the user was tabbing into).
     */
    const [submitAttempts, setSubmitAttempts] = useState(0);

    const errors = mergeErrors(serverErrors, clientErrors);

    const hasErrors = Object.keys(errors).length > 0;

    const validate = () => {
        // Inertia's `data` is the plain values object (v3), not a getter.
        const result = schema.safeParse(inertiaForm.data);

        if (result.success) {
            setClientErrors({});
            return true;
        }

        const next: FormErrorMap = {};
        const nested: FormErrorMap = {};

        for (const issue of result.error.issues) {
            const key = issue.path[0];

            if (typeof key !== 'string') {
                continue;
            }

            if (next[key] === undefined) {
                next[key] = issue.message;
            }

            if (issue.path.length > 1) {
                const path = issue.path.map(String).join('.');

                if (nested[path] === undefined) {
                    nested[path] = issue.message;
                }
            }
        }

        setClientErrors(next);
        setClientNestedErrors(nested);

        return false;
    };

    const validateField = (field: Extract<keyof T, string>, data?: T) => {
        const result = schema.safeParse(data ?? latestData.current);
        const message = result.success
            ? undefined
            : result.error.issues.find((issue) => String(issue.path[0]) === field)?.message;

        setClientErrors((current) => {
            if (message === undefined) {
                if (!(field in current)) {
                    return current;
                }

                const next: FormErrorMap = { ...current };
                delete next[field];

                return next;
            }

            if (current[field] === message) {
                return current;
            }

            return { ...current, [field]: message };
        });

        if (message === undefined) {
            setClientNestedErrors((current) => {
                let changed = false;
                const next: FormErrorMap = { ...current };

                for (const key of Object.keys(next)) {
                    if (key === field || key.startsWith(`${field}.`)) {
                        delete next[key];
                        changed = true;
                    }
                }

                return changed ? next : current;
            });
        }

        return message === undefined;
    };

    const touch = (field: Extract<keyof T, string>, data?: T) => {
        validateField(field, data);
    };

    const clearError = (field: Extract<keyof T, string>) => {
        /*
         * A functional update, not a copy of the render-time map: clearing two
         * fields in one event (the address autofill) must not make the second
         * call resurrect the first key from a stale snapshot.
         */
        setClientErrors((current) => {
            if (!(field in current)) {
                return current;
            }

            const next: FormErrorMap = { ...current };
            delete next[field];

            return next;
        });

        setClientNestedErrors((current) => {
            let changed = false;
            const next: FormErrorMap = { ...current };

            for (const key of Object.keys(next)) {
                if (key === field || key.startsWith(`${field}.`)) {
                    delete next[key];
                    changed = true;
                }
            }

            return changed ? next : current;
        });

        /*
         * Scope the server-error clear to this field. Clearing the whole bag
         * made typing in one input erase the error shown under another.
         *
         * A Fortify named bag (`updatePassword`, `updateProfileInformation`)
         * arrives as `{ bag: { field: message } }`, so `clearErrors(field)` is
         * a silent no-op for it — the flattening above would show the message
         * forever. Clear the owning bag (the smallest scope Inertia exposes)
         * before clearing the field itself.
         */
        for (const [bag, raw] of Object.entries(serverErrors ?? {})) {
            if (isErrorBag(raw) && Object.hasOwn(raw, field)) {
                clearServerErrors(bag as FormDataKeys<T>);
            }
        }

        for (const key of Object.keys(serverErrors ?? {})) {
            if (key === field || key.startsWith(`${field}.`)) {
                clearServerErrors(key as FormDataKeys<T>);
            }
        }
    };

    /** The same contract for an atomic multi-field write (address autofill). */
    const clearErrors = (fields: readonly string[]) => {
        if (fields.length === 0) {
            return;
        }

        setClientErrors((current) => {
            let changed = false;
            const next: FormErrorMap = { ...current };

            for (const field of fields) {
                if (field in next) {
                    delete next[field];
                    changed = true;
                }
            }

            return changed ? next : current;
        });

        setClientNestedErrors((current) => {
            let changed = false;
            const next: FormErrorMap = { ...current };

            for (const key of Object.keys(next)) {
                if (fields.some((field) => key === field || key.startsWith(`${field}.`))) {
                    delete next[key];
                    changed = true;
                }
            }

            return changed ? next : current;
        });

        for (const [bag, raw] of Object.entries(serverErrors ?? {})) {
            if (isErrorBag(raw) && fields.some((field) => Object.hasOwn(raw, field))) {
                clearServerErrors(bag as FormDataKeys<T>);
            }
        }

        for (const key of Object.keys(serverErrors ?? {})) {
            if (fields.some((field) => key === field || key.startsWith(`${field}.`))) {
                clearServerErrors(key as FormDataKeys<T>);
            }
        }
    };

    /*
     * `setData({ ... })` replaced the whole payload in Inertia v3.11: one
     * keystroke in a profile form collapsed `data` to a single key, and the
     * next render crashed an availability probe reading `email.trim()`. The
     * functional updater merges against `dataRef.current`, which is exactly
     * the contract these screens need.
     */
    const setField = <K extends Extract<keyof T, string>>(field: K, value: T[K]): void => {
        setData((previous) => ({ ...previous, [field]: value }) as T);
        clearError(field);
    };

    /**
     * A write to part of a list. `setField` drops every message under the field,
     * which hides the errors of the rows that were not touched; this drops the
     * list's own message and those of `changed` (`items.0.rate`) only.
     */
    const setFieldAt = <K extends Extract<keyof T, string>>(
        field: K,
        value: T[K],
        changed: readonly string[],
    ): void => {
        setData((previous) => ({ ...previous, [field]: value }) as T);
        setClientErrors((current) => {
            if (!(field in current)) {
                return current;
            }

            const next: FormErrorMap = { ...current };
            delete next[field];

            return next;
        });
        setClientNestedErrors((current) => {
            if (!changed.some((path) => path in current)) {
                return current;
            }

            const next: FormErrorMap = { ...current };

            for (const path of changed) {
                delete next[path];
            }

            return next;
        });

        for (const key of Object.keys(serverErrors ?? {})) {
            if (key === field || changed.includes(key)) {
                clearServerErrors(key as FormDataKeys<T>);
            }
        }
    };

    /** One atomic write for an address selection (seven fields, one render). */
    const setFields = (patch: Partial<T>): void => {
        const fields = Object.keys(patch);

        if (fields.length === 0) {
            return;
        }

        setData((previous) => ({ ...previous, ...patch }) as T);
        clearErrors(fields);
    };

    /*
     * `submit` must NOT focus here. It runs inside the submit event, before
     * React has committed the `aria-invalid` attributes a query would look for,
     * so on a first invalid submit (fields never blurred) it found nothing and
     * focus stayed on the submit button. `FormErrorSummary` focuses itself in
     * an effect, in the same commit that renders the errors — which also covers
     * a server 422 arriving after the visit. Its per-field links use
     * `focusFieldByName`.
     */
    const submit = (action: () => void) => {
        setSubmitAttempts((attempts) => attempts + 1);

        if (!validate()) {
            return;
        }
        action();
    };

    const fieldError = (field: string): string | undefined =>
        clientNestedErrors[field] ?? errors[field];

    return {
        form: inertiaForm,
        errors,
        nestedErrors: clientNestedErrors,
        fieldError,
        hasErrors,
        clientErrors,
        submitAttempts,
        validate,
        validateField,
        touch,
        clearError,
        clearErrors,
        setField,
        setFieldAt,
        setFields,
        submit,
    };
}

/**
 * Focus for a form that shows its errors only beside the fields: after a submit,
 * the first invalid control (or the form's `FormAlert`). A server answer that
 * arrives later does not pull the user out of a field they are typing in. Long
 * forms use `FormErrorSummary`, which does its own focusing.
 */
export function useFocusFirstInvalid(submitAttempts: number, errors: FormErrorMap): void {
    const count = Object.keys(errors).length;
    const previous = useRef({ attempts: submitAttempts, count });
    const awaitingServer = useRef(false);

    // An effect, so the `aria-invalid` attributes are already in the DOM.
    useEffect(() => {
        const last = previous.current;
        previous.current = { attempts: submitAttempts, count };

        const focusFirst = (): void => {
            document
                .querySelector<HTMLElement>('[data-form-alert], [aria-invalid="true"]')
                ?.focus();
        };

        if (submitAttempts > last.attempts) {
            awaitingServer.current = count === 0;

            if (count > 0) {
                focusFirst();
            }

            return;
        }

        if (awaitingServer.current && last.count === 0 && count > 0) {
            awaitingServer.current = false;

            if (
                !document.activeElement?.matches(
                    'input, textarea, select, [contenteditable="true"]',
                )
            ) {
                focusFirst();
            }
        }
    }, [submitAttempts, count]);
}

/**
 * For a form that is `inert` while saving, which drops focus to `<body>`. When
 * the save comes back rejected, focus the message that explains it: the first
 * `role="alert"` inside `alerts`. A successful save redirects, so the form
 * unmounts and there is nothing to find.
 */
export function useFocusOnRejection(
    processing: boolean,
    alerts: RefObject<HTMLElement | null>,
): void {
    const wasSent = useRef(false);

    useEffect(() => {
        if (processing) {
            wasSent.current = true;

            return;
        }

        if (wasSent.current) {
            wasSent.current = false;
            alerts.current?.querySelector<HTMLElement>('[role="alert"]')?.focus();
        }
    }, [processing, alerts]);
}

/**
 * Warn before a full page unload while a form has unsaved changes.
 *
 * Inertia's SPA navigation does not fire `beforeunload`; this covers tab close,
 * reload and external links. A dialog-based SPA guard belongs to the page that
 * owns the form.
 */
export function useUnsavedChangesWarning(isDirty: boolean): void {
    useEffect(() => {
        if (!isDirty) {
            return;
        }

        const handler = (event: BeforeUnloadEvent): void => {
            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', handler);

        return () => window.removeEventListener('beforeunload', handler);
    }, [isDirty]);
}

/**
 * The 422 bag a JSON write produces, in the shape the form kit renders.
 *
 * `requestJson` throws `HttpRequestError` with Laravel's field bag for a
 * validation failure; anything else (a 429 with no body, a dropped connection
 * surfacing as `TypeError`) is not field-specific and belongs in the dialog's
 * alert region instead. A dialog that writes outside an Inertia visit needs
 * exactly this mapping, and it must be the same mapping every time.
 */
export interface ServerErrorState {
    readonly fieldErrors: Readonly<Record<string, string>>;
    readonly serverError: string | null;
}

/** The idle state — pass it to `useState` so "no error" is one named value. */
export const NO_SERVER_ERROR: ServerErrorState = { fieldErrors: {}, serverError: null };

export function serverErrorFrom(cause: unknown, fallback: string): ServerErrorState {
    if (cause instanceof HttpRequestError) {
        const fieldErrors = { ...cause.fieldErrors };

        return {
            fieldErrors,
            serverError: Object.keys(fieldErrors).length === 0 ? cause.message : null,
        };
    }

    return {
        fieldErrors: {},
        serverError: cause instanceof Error && cause.message !== '' ? cause.message : fallback,
    };
}
