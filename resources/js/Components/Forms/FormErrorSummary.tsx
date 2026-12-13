/**
 * FormErrorSummary — lists the fields that need attention, announced once, with
 * a link that focuses each offending control.
 *
 * A message is printed ONCE. When a field already shows its own inline error
 * (`aria-invalid` control with the same `name`) the summary lists only its
 * label, so the same sentence is never on screen twice. A key with no inline
 * home — a server error such as `starts_at` or `message`, or a field inside an
 * unmounted tab — keeps its message here, because the summary is then the only
 * place the user can read it. Whenever the DOM cannot prove a field shows its
 * message, the summary prints it: the fallback is repetition, never silence.
 *
 * The summary also exists for the user who never reaches the inline errors: a
 * long form, a server 422, a keyboard user who submitted with Enter from the
 * last field, or an error inside a hidden tab (`onFieldFocus` switches to it).
 * `role="alert"` announces the block, and each item focuses its control by
 * `name`.
 *
 * The block focuses ITSELF, in an effect, once per submit: either right away
 * (client errors) or when the server's 422 arrives afterwards. The handler runs
 * before React commits the fields' `aria-invalid`, so focusing from the submit
 * handler finds nothing. A blur validation never steals focus.
 */
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { focusFieldByName } from '@/lib/forms';

interface FormErrorSummaryProps {
    errors: Record<string, string | undefined>;
    /** Optional field → label map. Falls back to a humanised field name. */
    labels?: Record<string, string>;
    /** Defaults to focusing the control by its `name` attribute. */
    onFieldFocus?: (field: string) => void;
    /**
     * The `submitAttempts` counter from `useZodForm`. The summary focuses itself
     * only when this counter advances and errors exist — never when a blur
     * validation adds a first error, which used to steal focus from the field
     * the user was tabbing into. Defaults to 0 (no automatic focus).
     */
    submitAttempts?: number;
}

const humanize = (field: string): string =>
    field
        .replace(/[_-]+/g, ' ')
        .replace(/([a-z\d])([A-Z])/g, '$1 $2')
        .replace(/^\w/, (character) => character.toUpperCase());

/**
 * True when `field` already shows its message beside it: the field kit marks that
 * message with `data-error-for`, and a control of its own may carry
 * `aria-invalid` under the field's name.
 */
const showsInlineError = (root: ParentNode, field: string): boolean => {
    const escaped = CSS.escape(field);

    return (
        root.querySelector(
            `[data-error-for="${escaped}"], [name="${escaped}"][aria-invalid="true"], [data-field="${escaped}"][aria-invalid="true"]`,
        ) !== null
    );
};

const TEXT_CONTROL = 'input, textarea, select, [contenteditable="true"]';

export default function FormErrorSummary({
    errors,
    labels,
    onFieldFocus = focusFieldByName,
    submitAttempts = 0,
}: FormErrorSummaryProps) {
    const keys = Object.keys(errors);
    const containerRef = useRef<HTMLDivElement>(null);
    const lastSubmitAttempt = useRef(0);
    const awaitingServer = useRef(false);
    const [standalone, setStandalone] = useState<readonly string[]>([]);

    /*
     * Synchronising with the DOM, not deriving state from props: only the
     * committed fields know whether they show their own message. A layout
     * effect runs after every field's `aria-invalid` is committed and before
     * paint, so the first frame is already right. A field can also appear or go
     * without the errors changing (a tab opening), and the summary is not
     * re-rendered for that, so it watches the form. The equality guard makes a
     * check that finds nothing new a no-op, so it cannot loop.
     */
    useLayoutEffect(() => {
        // Inside a form, only that form's fields count; a page with two forms
        // must not let one hide the other's message.
        const root = containerRef.current?.closest('form') ?? document.body;

        const check = (): void => {
            const next = Object.keys(errors).filter((field) => !showsInlineError(root, field));

            setStandalone((current) =>
                current.length === next.length &&
                current.every((field, index) => field === next[index])
                    ? current
                    : next,
            );
        };

        check();

        if (Object.keys(errors).length === 0) {
            return;
        }

        const observer = new MutationObserver(check);
        observer.observe(root, {
            subtree: true,
            childList: true,
            attributeFilter: ['aria-invalid', 'data-error-for'],
        });

        return () => observer.disconnect();
    }, [errors]);

    useEffect(() => {
        if (submitAttempts > lastSubmitAttempt.current) {
            lastSubmitAttempt.current = submitAttempts;
            // Client errors focus now; otherwise the server's 422 may still arrive.
            awaitingServer.current = keys.length === 0;

            if (keys.length > 0) {
                containerRef.current?.focus();
            }

            return;
        }

        if (awaitingServer.current && keys.length > 0) {
            awaitingServer.current = false;

            // Do not pull the user out of a field they are already correcting.
            if (!document.activeElement?.matches(TEXT_CONTROL)) {
                containerRef.current?.focus();
            }
        }
    }, [submitAttempts, keys.length]);

    if (keys.length === 0) {
        return null;
    }

    return (
        <div
            ref={containerRef}
            role="alert"
            tabIndex={-1}
            className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2.5 text-sm"
        >
            <p className="font-medium text-aq-danger-strong">
                Please fix the following {keys.length === 1 ? 'error' : 'errors'}:
            </p>

            <ul className="mt-1 list-disc space-y-0.5 ps-5">
                {keys.map((field) => (
                    <li key={field} className="text-aq-danger-strong">
                        <button
                            type="button"
                            onClick={() => onFieldFocus(field)}
                            className="text-left underline underline-offset-2 transition-colors duration-150 hover:text-aq-danger focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                        >
                            <span className="font-medium">
                                {labels?.[field] ?? humanize(field)}
                                {standalone.includes(field) ? ':' : ''}
                            </span>
                            {standalone.includes(field) ? <> {errors[field]}</> : null}
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}
