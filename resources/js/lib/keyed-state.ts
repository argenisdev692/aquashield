/**
 * Local state that belongs to a key: a result set, a server value, a URL.
 *
 * When the key changes the state starts over, during that same render, so no
 * render, query or event handler ever sees the previous key's value. Resetting
 * in an effect is one render too late (it already ran a request for page 3 of a
 * new period).
 */
import { useState, type Dispatch, type SetStateAction } from 'react';

export function useKeyedState<T>(key: unknown, create: () => T): [T, Dispatch<SetStateAction<T>>] {
    const [stored, setStored] = useState(() => ({ key, value: create() }));
    let value = stored.value;

    if (!Object.is(stored.key, key)) {
        value = create();
        setStored({ key, value });
    }

    const setValue = (next: SetStateAction<T>): void => {
        setStored((current) => {
            const resolved =
                typeof next === 'function' ? (next as (previous: T) => T)(current.value) : next;

            return Object.is(resolved, current.value)
                ? current
                : { key: current.key, value: resolved };
        });
    };

    return [value, setValue];
}
