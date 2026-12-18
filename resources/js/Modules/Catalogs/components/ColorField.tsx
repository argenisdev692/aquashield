/**
 * An optional `#RRGGBB` value. The text input is the field itself (label, error,
 * keyboard, screen reader); the picker and the swatches only write into it.
 */
import { Check } from 'lucide-react';
import { TextField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { cn } from '@/lib/utils';
import { EMPTY_PICKER_COLOR, formatHexInput, HEX_COLOR, readableInk } from '@/lib/color';
import type { CatalogOption } from '../definitions';
import ColorBadge, { INK_CLASS } from '@/Components/ColorBadge';

const CONTROL_FOCUS =
    'transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

interface ColorFieldProps {
    label: string;
    name: string;
    value: string;
    onChange: (value: string) => void;
    onBlur?: () => void;
    error?: string;
    hint?: string;
    disabled?: boolean;
    presets: readonly CatalogOption[];
    /** The text shown on the chosen colour. */
    preview: string;
}

export default function ColorField({
    value,
    onChange,
    presets,
    preview,
    disabled = false,
    ...field
}: ColorFieldProps) {
    const valid = HEX_COLOR.test(value);

    return (
        <div className="flex flex-col gap-3">
            <TextField
                {...field}
                value={value}
                onChange={onChange}
                format={formatHexInput}
                disabled={disabled}
                autocomplete="off"
            />

            <div role="group" aria-label="Color choices" className="flex flex-wrap gap-2">
                <input
                    type="color"
                    aria-label="Pick a custom color"
                    value={valid ? value.toLowerCase() : EMPTY_PICKER_COLOR}
                    onChange={(event) => onChange(event.target.value.toUpperCase())}
                    disabled={disabled}
                    className={cn(
                        'h-8 w-11 cursor-pointer rounded-md border border-surface-300 bg-transparent p-0.5 dark:border-surface-600',
                        CONTROL_FOCUS,
                    )}
                />

                {presets.map((preset) => {
                    const selected = value.toUpperCase() === preset.value;

                    return (
                        <button
                            key={preset.value}
                            type="button"
                            aria-label={preset.label}
                            aria-pressed={selected}
                            title={preset.label}
                            disabled={disabled}
                            onClick={() => onChange(preset.value)}
                            className={cn(
                                'grid size-8 cursor-pointer place-items-center rounded-md border border-surface-300 forced-color-adjust-none dark:border-surface-600',
                                INK_CLASS[readableInk(preset.value)],
                                CONTROL_FOCUS,
                            )}
                            style={{ backgroundColor: preset.value }}
                        >
                            {/* A tick, so the choice is not shown by colour alone. */}
                            {selected ? <Check className="size-4" aria-hidden="true" /> : null}
                        </button>
                    );
                })}

                <Button
                    type="button"
                    variant="outline"
                    className="h-8"
                    disabled={disabled || value === ''}
                    onClick={() => onChange('')}
                >
                    No color
                </Button>
            </div>

            <p className="flex min-w-0 items-center gap-2 text-sm text-surface-600 dark:text-surface-300">
                Preview
                {valid ? <ColorBadge color={value}>{preview}</ColorBadge> : <span>No color</span>}
            </p>
        </div>
    );
}
