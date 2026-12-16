/**
 * OtpField — segmented one-time-code input.
 *
 * A group of single-digit inputs is the visual contract operators expect, but
 * paste, Backspace and arrow keys are handled explicitly so it stays usable
 * without a mouse. Multi-character input (browser/OS one-time-code autofill)
 * is distributed across the remaining slots instead of being truncated, and
 * focusing a filled slot selects its digit so typing replaces it.
 *
 * The submitted value is the hidden `name` input; the visible slots never
 * leak partial form keys, and a native serialisation still carries the whole
 * code.
 */
import { useRef } from 'react';
import { Input } from '@/Components/ui/input';
import FieldShell from './FieldShell';

interface OtpFieldProps {
    label: string;
    name: string;
    value: string;
    onChange: (value: string) => void;
    onComplete?: (value: string) => void;
    onBlur?: () => void;
    error?: string;
    hint?: string;
    required?: boolean;
    disabled?: boolean;
    length?: number;
    autoFocus?: boolean;
}

const normalise = (value: string, length: number): string[] =>
    Array.from({ length }, (_, index) => value.replace(/\D/g, '')[index] ?? '');

export default function OtpField({
    label,
    name,
    value,
    onChange,
    onComplete,
    onBlur,
    error,
    hint,
    required = false,
    disabled = false,
    length = 6,
    autoFocus = false,
}: OtpFieldProps) {
    const digits = normalise(value, length);
    const inputs = useRef<Array<HTMLInputElement | null>>([]);
    const completed = useRef('');

    const commit = (next: string[]) => {
        const joined = next.join('');
        onChange(joined);

        if (joined.length === length && joined !== completed.current) {
            completed.current = joined;
            onComplete?.(joined);
        }

        if (joined.length < length) {
            completed.current = '';
        }
    };

    const focusAt = (index: number): void => {
        inputs.current[Math.max(0, Math.min(index, length - 1))]?.focus();
    };

    /**
     * Apply an input event to the slots.
     *
     * `raw` can be one digit (typing), a full code (autofill), or two digits
     * when the user types over a filled slot that was not selected. The last
     * case arrives as `old + new`; the new digit wins so correcting a typo
     * does not shift the code.
     */
    const distribute = (index: number, raw: string): void => {
        const typed = raw.replace(/\D/g, '');

        if (typed === '') {
            const next = [...digits];
            next[index] = '';
            commit(next);

            return;
        }

        const previous = digits[index] ?? '';
        const characters =
            typed.length === 2 && previous !== '' && typed.startsWith(previous)
                ? typed.slice(1)
                : typed;

        const next = [...digits];

        for (let offset = 0; offset < characters.length && index + offset < length; offset += 1) {
            next[index + offset] = characters[offset] ?? '';
        }

        commit(next);
        focusAt(index + characters.length);
    };

    const handlePaste = (index: number, text: string): void => {
        const code = text.replace(/\D/g, '');
        // A whole code belongs to the whole field, whichever box received it.
        const start = code.length >= length ? 0 : index;
        const pasted = code.slice(0, length - start);

        if (pasted === '') {
            return;
        }

        const next = [...digits];

        for (let offset = 0; offset < pasted.length; offset += 1) {
            next[start + offset] = pasted[offset] ?? '';
        }

        commit(next);
        focusAt(start + pasted.length);
    };

    return (
        <FieldShell
            label={label}
            name={name}
            error={error}
            hint={hint}
            required={required}
            className="items-center text-center"
        >
            {({ id, describedBy, invalid }) => (
                <div
                    role="group"
                    aria-label={label}
                    aria-describedby={describedBy}
                    onBlur={(event) => {
                        if (!event.currentTarget.contains(event.relatedTarget as Node | null)) {
                            onBlur?.();
                        }
                    }}
                >
                    {/* One row, always. The slots share the row and may shrink
                        (min-w-0) instead of wrapping the sixth box onto a
                        second line on a 360px phone. */}
                    <div className="flex justify-center gap-1.5 sm:gap-2">
                        {digits.map((digit, index) => (
                            <Input
                                key={index}
                                ref={(element) => {
                                    inputs.current[index] = element;
                                }}
                                id={index === 0 ? id : `${id}-${index}`}
                                type="text"
                                inputMode="numeric"
                                autoComplete={index === 0 ? 'one-time-code' : 'off'}
                                pattern="[0-9]*"
                                value={digit}
                                disabled={disabled}
                                autoFocus={autoFocus && index === 0}
                                aria-label={`${label} digit ${index + 1} of ${length}`}
                                aria-invalid={invalid || undefined}
                                aria-describedby={describedBy}
                                className="h-11 w-9 min-w-0 shrink px-0 text-center font-mono text-lg sm:w-10"
                                onChange={(event) => distribute(index, event.target.value)}
                                onFocus={(event) => event.currentTarget.select()}
                                onPaste={(event) => {
                                    event.preventDefault();
                                    handlePaste(index, event.clipboardData.getData('text'));
                                }}
                                onKeyDown={(event) => {
                                    if (event.key === 'Backspace' && digit === '' && index > 0) {
                                        event.preventDefault();
                                        const next = [...digits];
                                        next[index - 1] = '';
                                        commit(next);
                                        focusAt(index - 1);
                                    }

                                    if (event.key === 'ArrowLeft' && index > 0) {
                                        event.preventDefault();
                                        focusAt(index - 1);
                                    }

                                    if (event.key === 'ArrowRight' && index < length - 1) {
                                        event.preventDefault();
                                        focusAt(index + 1);
                                    }
                                }}
                            />
                        ))}
                    </div>

                    {/* The whole code is the form value; the visible slots are
                        presentation. A native submit or FormData snapshot uses
                        this input, never a single digit. */}
                    <input type="hidden" name={name} value={value} />
                </div>
            )}
        </FieldShell>
    );
}
