/** Two or three exclusive choices as pills. Native radios, so arrows work. */
import { useId } from 'react';
import { cn } from '@/lib/utils';

interface ChoiceToggleProps<T extends string> {
    label: string;
    value: T;
    options: ReadonlyArray<{ value: T; label: string }>;
    onChange: (value: T) => void;
}

export default function ChoiceToggle<T extends string>({
    label,
    value,
    options,
    onChange,
}: ChoiceToggleProps<T>) {
    const name = useId();

    return (
        <fieldset className="flex flex-wrap gap-2">
            <legend className="sr-only">{label}</legend>
            {options.map((option) => (
                <label
                    key={option.value}
                    className={cn(
                        'cursor-pointer rounded-full border px-5 py-2 text-sm font-semibold transition-colors duration-150 motion-reduce:transition-none has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-aq-focus',
                        option.value === value
                            ? 'border-aq-action bg-aq-action text-aq-action-ink ring-2 ring-aq-accent'
                            : 'border-aq-content-line bg-surface-50 text-surface-700 hover:bg-surface-100 dark:bg-surface-800 dark:text-surface-200 dark:hover:bg-surface-700',
                    )}
                >
                    <input
                        type="radio"
                        className="sr-only"
                        name={name}
                        value={option.value}
                        checked={option.value === value}
                        onChange={() => onChange(option.value)}
                    />
                    {option.label}
                </label>
            ))}
        </fieldset>
    );
}
