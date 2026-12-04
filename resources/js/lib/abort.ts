import { useEffect, type RefObject } from 'react';

/** Abort whatever request the ref still holds when its owner unmounts. */
export function useAbortOnUnmount(controller: RefObject<AbortController | null>): void {
    useEffect(
        () => () => {
            controller.current?.abort();
            controller.current = null;
        },
        [controller],
    );
}
