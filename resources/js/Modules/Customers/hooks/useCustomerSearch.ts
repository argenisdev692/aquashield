/**
 * The picker dialog's results for what has been typed. Debounced, and the
 * superseded request is aborted, so an older answer cannot replace a newer one.
 * Not a TanStack Query for the reason `searchCustomers` gives: nothing outlives
 * the dialog.
 */
import { useEffect, useState } from 'react';
import { useDebouncedValue } from '@/lib/debounce';
import type { Option } from '../definitions';
import { searchCustomers } from './searchCustomers';

const DEBOUNCE_MS = 250;

interface Answer {
    term: string;
    options: Option[];
    failed: boolean;
}

export function useCustomerSearch(term: string) {
    const debounced = useDebouncedValue(term, DEBOUNCE_MS);
    const [answer, setAnswer] = useState<Answer | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        const settle = (options: Option[], failed: boolean): void => {
            if (!controller.signal.aborted) {
                setAnswer({ term: debounced, options, failed });
            }
        };

        searchCustomers(debounced, controller.signal).then(
            (found) =>
                settle(
                    found.map((option) => ({ value: String(option.value), label: option.label })),
                    false,
                ),
            () => settle([], true),
        );

        return () => controller.abort();
    }, [debounced]);

    return {
        options: answer?.options ?? [],
        searching: answer?.term !== debounced,
        failed: answer?.term === debounced && answer.failed,
    };
}
