/**
 * Local edit: focus uses the shell's `aq-focus` colour. Upstream's half-opacity
 * ring is under the 3:1 floor (WCAG 1.4.11).
 */
import * as React from 'react';
import { cn } from 'cn';

function Textarea({ className, ...props }: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            data-slot="textarea"
            className={cn(
                'flex field-sizing-content min-h-16 w-full rounded-lg border border-content-border bg-surface-0 px-2.5 py-2 text-base transition-colors placeholder:text-surface-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus disabled:cursor-not-allowed disabled:bg-surface-200 disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 md:text-sm dark:bg-surface-950 dark:disabled:bg-surface-700 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40',
                className,
            )}
            {...props}
        />
    );
}

export { Textarea };
