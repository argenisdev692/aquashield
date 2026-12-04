import { useEffect, useState } from 'react';

/**
 * Debounce a typed value, not the request, so a query key stays stable while the
 * user types. An emptied field has nothing to wait for and clears at once.
 */
export function useDebouncedValue(value: string, delay: number): string {
    const [debounced, setDebounced] = useState(value);

    if (value === '' && debounced !== '') {
        setDebounced('');
    }

    useEffect(() => {
        if (value === '') {
            return;
        }

        const timer = window.setTimeout(() => setDebounced(value), delay);

        return () => window.clearTimeout(timer);
    }, [value, delay]);

    return value === '' ? '' : debounced;
}
