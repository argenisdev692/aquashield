import { useEffect, useEffectEvent } from 'react';

/**
 * Tell a parent whether this form has unsaved changes, and withdraw the claim
 * when the form unmounts. The callback's identity does not matter: it is read at
 * call time, so the parent never has to memoize it.
 */
export function useReportDirty(isDirty: boolean, report?: (dirty: boolean) => void): void {
    const emit = useEffectEvent((dirty: boolean) => report?.(dirty));

    useEffect(() => {
        emit(isDirty);

        return () => emit(false);
    }, [isDirty]);
}
