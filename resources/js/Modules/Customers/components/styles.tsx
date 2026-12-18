/**
 * The text styles the customer and property screens share. A `.tsx` file, so
 * Tailwind's `@source` scan of the components is sure to see the classes.
 */
export const MUTED = 'text-surface-600 dark:text-surface-300';

/** A link inside running text or a table cell. */
export const CONTACT_LINK =
    'rounded-sm underline-offset-2 transition-colors duration-150 hover:text-aq-accent-text hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

/** The name or address that opens a record. */
export const RECORD_LINK = `${CONTACT_LINK} font-medium text-surface-900 dark:text-surface-0`;
