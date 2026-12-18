import { cn } from '@/lib/utils';
import { HEX_COLOR, readableInk } from '@/lib/color';

export const INK_CLASS = {
    light: 'text-aq-swatch-light',
    dark: 'text-aq-swatch-dark',
} as const;

/**
 * A label on the record's own colour. The text carries the meaning, never the
 * fill alone, and `forced-color-adjust-none` keeps both under high contrast.
 */
export default function ColorBadge({ color, children }: { color: string; children: string }) {
    // Only a well-formed value reaches `style`.
    if (!HEX_COLOR.test(color)) {
        return <span>{children}</span>;
    }

    return (
        <span
            className={cn(
                'inline-flex max-w-full items-center rounded-full border border-surface-300 px-2.5 py-0.5 text-xs font-semibold forced-color-adjust-none dark:border-surface-600',
                INK_CLASS[readableInk(color)],
            )}
            style={{ backgroundColor: color }}
        >
            <span className="truncate">{children}</span>
        </span>
    );
}
