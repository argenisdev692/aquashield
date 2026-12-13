/**
 * FieldShell — label + control + hint + error with ARIA wiring.
 * React port of the Vue Form Kit FieldShell.
 *
 * Provides ids derived from the field name so FormErrorSummary can link
 * to the control, and hint/error ids referenced through aria-describedby.
 */
import { useId } from 'react';
import { cn } from '@/lib/utils';

export interface FieldShellRenderProps {
    id: string;
    describedBy?: string;
    /**
     * Id of the visible label text. Set when `labelAs="group"`: a `<label for>`
     * only binds to a labelable element, so a call site whose control is a
     * `contenteditable` textbox must name it with `aria-labelledby` instead.
     */
    labelledBy?: string;
    invalid: boolean;
}

interface FieldShellProps {
    label: string;
    name?: string;
    hint?: string;
    error?: string;
    required?: boolean;
    invalid?: boolean;
    id?: string;
    /**
     * How the visible label is rendered. `label` (default) emits
     * `<label htmlFor>` for a native form control. `group` emits `<span id>` and
     * exposes `labelledBy` through the render props — use it for controls a
     * label cannot be associated with (rich-text `contenteditable` elements),
     * where `<label for>` is inert: clicking it does not focus the control and
     * the name is never applied.
     */
    labelAs?: 'label' | 'group';
    /**
     * Layout overrides for the whole shell. Only the OTP field uses it today:
     * a segmented code sits centred on the card, so its label and error have
     * to share that axis or the block reads as two left/centre halves.
     */
    className?: string;
    children: React.ReactNode | ((props: FieldShellRenderProps) => React.ReactNode);
}

export default function FieldShell({
    label,
    name = 'field',
    hint,
    error,
    required = false,
    invalid = false,
    id: propId,
    labelAs = 'label',
    className,
    children,
}: FieldShellProps) {
    const uid = useId();
    const safeName = name.replace(/[^a-zA-Z0-9_-]/g, '-');
    const id = propId || `${safeName}-${uid}`;
    const labelId = `${id}-label`;
    const hintId = `${id}-hint`;
    const errorId = `${id}-error`;
    const labelClass = 'text-sm font-medium text-surface-800 dark:text-surface-100';

    // Two steps: React Compiler cannot lower the `||` around this expression.
    const describedByIds = [hint && !error ? hintId : undefined, error ? errorId : undefined]
        .filter(Boolean)
        .join(' ');
    const describedBy = describedByIds || undefined;

    const isInvalid = invalid || Boolean(error);

    const labelContent = (
        <>
            {label}
            {required && (
                <>
                    <span className="text-aq-danger-strong" aria-hidden>
                        *
                    </span>
                    <span className="sr-only">(required)</span>
                </>
            )}
        </>
    );

    return (
        <div className={cn('flex flex-col gap-1.5', className)}>
            {labelAs === 'group' ? (
                <span id={labelId} className={labelClass}>
                    {labelContent}
                </span>
            ) : (
                <label htmlFor={id} className={labelClass}>
                    {labelContent}
                </label>
            )}

            {typeof children === 'function'
                ? children({
                      id,
                      describedBy,
                      labelledBy: labelAs === 'group' ? labelId : undefined,
                      invalid: isInvalid,
                  })
                : children}

            {hint && !error && (
                <p id={hintId} className="text-xs text-surface-600 dark:text-surface-300">
                    {hint}
                </p>
            )}

            {error && (
                <p
                    data-error-for={name}
                    id={errorId}
                    role="alert"
                    className="text-xs font-medium text-aq-danger-strong"
                >
                    {error}
                </p>
            )}
        </div>
    );
}
