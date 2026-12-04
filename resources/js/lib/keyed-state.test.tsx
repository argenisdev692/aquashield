// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { act, cleanup, renderHook } from '@testing-library/react';
import { useKeyedState } from './keyed-state';

afterEach(() => {
    cleanup();
});

describe('useKeyedState', () => {
    it('keeps updates while the key is the same and starts over when it changes', () => {
        const seen: string[] = [];
        const view = renderHook(
            ({ scope }) => {
                const state = useKeyedState(scope, () => 1);
                seen.push(`${scope}:${state[0]}`);

                return state;
            },
            { initialProps: { scope: 'a' } },
        );

        act(() => view.result.current[1]((page) => page + 2));
        expect(view.result.current[0]).toBe(3);

        view.rerender({ scope: 'b' });
        expect(view.result.current[0]).toBe(1);
        // Not even the render that received the new key may see the old value.
        expect(seen).not.toContain('b:3');

        view.rerender({ scope: 'a' });
        expect(view.result.current[0]).toBe(1);
    });
});
