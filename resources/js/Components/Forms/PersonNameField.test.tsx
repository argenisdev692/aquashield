// @vitest-environment jsdom
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { optionalPersonNameSchema, personNameSchema } from '@/lib/names';
import PersonNameField from './PersonNameField';

afterEach(cleanup);

const blurred = vi.fn<(name: string) => void>();

function Harness() {
    const [value, setValue] = useState('');

    return (
        <PersonNameField
            label="First name"
            name="first_name"
            value={value}
            onChange={setValue}
            onBlur={blurred}
        />
    );
}

const input = () => screen.getByRole<HTMLInputElement>('textbox', { name: /First name/ });
const type = (value: string) => fireEvent.change(input(), { target: { value } });

describe('PersonNameField', () => {
    it.each([
        ['o’brien', "O'Brien"],
        ['ana-maria  lopez', 'Ana-Maria Lopez'],
        ['jo4hn!', 'John'],
        ['aaaron', 'Aaron'],
    ])('shapes %s while it is typed', (typed, shown) => {
        render(<Harness />);

        type(typed);

        expect(input().value).toBe(shown);
    });

    it('tidies on blur and hands the tidy name on', () => {
        render(<Harness />);

        type('MARIA ');
        fireEvent.blur(input());

        expect(input().value).toBe('Maria');
        expect(blurred).toHaveBeenLastCalledWith('Maria');
    });

    it('keeps the caret where the user is editing', () => {
        render(<Harness />);
        type('John');

        // A refused digit typed after the "J".
        input().focus();
        fireEvent.change(input(), { target: { value: 'J4ohn', selectionStart: 2 } });

        expect(input().value).toBe('John');
        expect(input().selectionStart).toBe(1);
    });
});

describe('person name schema', () => {
    it('matches the server contract', () => {
        expect(personNameSchema('first name').safeParse('').success).toBe(false);
        expect(optionalPersonNameSchema.safeParse('').success).toBe(true);
        expect(optionalPersonNameSchema.safeParse("O'Brien").success).toBe(true);
        expect(optionalPersonNameSchema.safeParse('R2D2').success).toBe(false);
        expect(optionalPersonNameSchema.safeParse('Jooohn').success).toBe(false);
    });
});
