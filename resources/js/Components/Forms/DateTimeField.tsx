/**
 * DateTimeField — local wall-clock date + time for a `datetime-local` input.
 *
 * The wire value stays a string; the page converts it to UTC at submit time.
 * `FieldShell` supplies the label/hint/error ids and the focus ring.
 */
import { useId } from 'react';
import FieldShell from './FieldShell';
import { Input } from '@/Components/ui/input';

interface DateTimeFieldProps {
    label: string;
    name: string;
    value: string;
    onChange: (value: string) => void;
    onBlur?: () => void;
    error?: string;
    hint?: string;
    required?: boolean;
    disabled?: boolean;
    min?: string;
    max?: string;
}

export default function DateTimeField({
    label,
    name,
    value,
    onChange,
    onBlur,
    error,
    hint,
    required = false,
    disabled = false,
    min,
    max,
}: DateTimeFieldProps) {
    const uid = useId();
    const id = `${name.replace(/[^a-zA-Z0-9_-]/g, '-')}-${uid}`;

    return (
        <FieldShell id={id} label={label} name={name} error={error} hint={hint} required={required}>
            {({ describedBy, invalid }) => (
                <Input
                    id={id}
                    name={name}
                    type="datetime-local"
                    value={value}
                    min={min}
                    max={max}
                    onChange={(event) => onChange(event.target.value)}
                    onBlur={onBlur}
                    disabled={disabled}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    className={error ? 'border-aq-danger' : undefined}
                />
            )}
        </FieldShell>
    );
}
