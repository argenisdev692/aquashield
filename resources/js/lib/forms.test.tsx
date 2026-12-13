// @vitest-environment jsdom
import { act, renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { z } from 'zod';
import { useZodForm } from './forms';

/**
 * Regression for Inertia v3.11: `setData({ ... })` replaces the entire form
 * payload. One keystroke used to collapse the Users profile form to a single
 * key, and the next render crashed the availability probe reading `email`.
 */
const schema = z.object({
    first_name: z.string().min(1, 'Enter a first name'),
    last_name: z.string(),
    email: z.string().email('Enter a valid email address'),
    zip_code: z.string(),
    city: z.string(),
});

const initial = {
    first_name: 'Ana',
    last_name: 'Diaz',
    email: 'ana@example.com',
    zip_code: '',
    city: '',
};

const useHarness = () => useZodForm({ initial, schema });

describe('useZodForm field writes', () => {
    it('merges a single field instead of replacing the payload', () => {
        const { result } = renderHook(useHarness);

        act(() => {
            result.current.setField('first_name', 'Ana María');
        });

        expect(result.current.form.data).toEqual({
            ...initial,
            first_name: 'Ana María',
        });
        expect(result.current.form.data.email).toBe('ana@example.com');
    });

    it('exposes nested array errors and clears them with the array field', () => {
        const nestedSchema = z.object({
            items: z.array(z.object({ title: z.string().min(1, 'Required') })),
        });
        const nestedInitial = { items: [{ title: '' }] };
        const { result } = renderHook(() =>
            useZodForm({ initial: nestedInitial, schema: nestedSchema }),
        );

        act(() => {
            result.current.submit(() => undefined);
        });

        expect(result.current.clientErrors.items).toBe('Required');
        expect(result.current.nestedErrors['items.0.title']).toBe('Required');
        expect(result.current.fieldError('items.0.title')).toBe('Required');

        act(() => {
            result.current.setField('items', [{ title: 'Fixed' }]);
        });

        expect(result.current.clientErrors.items).toBeUndefined();
        expect(result.current.nestedErrors['items.0.title']).toBeUndefined();
    });

    it('applies a multi-field patch in one write', () => {
        const { result } = renderHook(useHarness);

        act(() => {
            result.current.setFields({ zip_code: '08001', city: 'Barcelona' });
        });

        expect(result.current.form.data).toEqual({
            ...initial,
            zip_code: '08001',
            city: 'Barcelona',
        });
    });

    it('clears two client errors in one atomic update', () => {
        const { result } = renderHook(useHarness);

        act(() => {
            result.current.setFields({ first_name: '', email: 'not-an-email' });
        });

        act(() => {
            result.current.touch('first_name');
            result.current.touch('email');
        });

        expect(result.current.clientErrors.first_name).toBe('Enter a first name');
        expect(result.current.clientErrors.email).toBe('Enter a valid email address');

        act(() => {
            result.current.setFields({ first_name: 'Ana', email: 'ana@example.com' });
        });

        expect(result.current.clientErrors.first_name).toBeUndefined();
        expect(result.current.clientErrors.email).toBeUndefined();
    });
});

/*
 * The React Compiler skips a field only while its callbacks and error keep their
 * identity. Tests run without the compiler, so this holds what it builds on: a
 * keystroke in a field with no error leaves Inertia's error bag alone.
 */
describe('useZodForm and unchanged fields', () => {
    const mount = () =>
        renderHook(() =>
            useZodForm({
                initial: { name: '', city: '' },
                schema: z.object({ name: z.string(), city: z.string().min(1, 'Enter the city') }),
            }),
        );

    it('keeps the error bag when the field written has no server error', () => {
        const { result } = mount();
        const errors = result.current.form.errors;

        act(() => result.current.setField('name', 'a'));
        act(() => result.current.setFields({ name: 'ab', city: 'x' }));

        expect(result.current.form.errors).toBe(errors);
    });

    it('still clears the server error of the field written', () => {
        const { result } = mount();

        act(() => result.current.form.setError({ name: 'Taken', city: 'Unknown' }));
        act(() => result.current.setField('name', 'a'));

        expect(result.current.errors).toEqual({ city: 'Unknown' });

        act(() => result.current.setFields({ city: 'x' }));

        expect(result.current.errors).toEqual({});
    });

    it('validates what is in the field when it is left', () => {
        const { result } = mount();

        act(() => result.current.touch('city'));
        expect(result.current.errors.city).toBe('Enter the city');

        act(() => result.current.setField('city', 'Houston'));
        act(() => result.current.touch('city'));
        expect(result.current.errors.city).toBeUndefined();
    });
});
