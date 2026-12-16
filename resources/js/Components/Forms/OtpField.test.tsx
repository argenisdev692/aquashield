// @vitest-environment jsdom
import { useState } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import OtpField from './OtpField';

afterEach(cleanup);

function Harness({ initial = '' }: { initial?: string }) {
    const [value, setValue] = useState(initial);

    return (
        <OtpField label="Sign-in code" name="code" value={value} onChange={setValue} autoFocus />
    );
}

const slots = (): HTMLInputElement[] => screen.getAllByRole('textbox') as HTMLInputElement[];

describe('OtpField', () => {
    it('keeps the whole code in the named hidden input', () => {
        const { container } = render(<Harness initial="123456" />);

        const hidden = container.querySelector<HTMLInputElement>('input[type="hidden"]');

        expect(hidden?.name).toBe('code');
        expect(hidden?.value).toBe('123456');
        expect(slots().map((slot) => slot.value)).toEqual(['1', '2', '3', '4', '5', '6']);
    });

    it('distributes a multi-character value (one-time-code autofill)', () => {
        render(<Harness />);

        fireEvent.change(slots()[0]!, { target: { value: '123456' } });

        expect(slots().map((slot) => slot.value)).toEqual(['1', '2', '3', '4', '5', '6']);
    });

    it('distributes a pasted code from the focused slot', () => {
        render(<Harness />);

        fireEvent.paste(slots()[0]!, {
            clipboardData: { getData: () => '654321' },
        });

        expect(slots().map((slot) => slot.value)).toEqual(['6', '5', '4', '3', '2', '1']);
    });

    it('fills the whole field when a full code is pasted into a later slot', () => {
        render(<Harness />);

        fireEvent.paste(slots()[3]!, {
            clipboardData: { getData: () => '654321' },
        });

        expect(slots().map((slot) => slot.value)).toEqual(['6', '5', '4', '3', '2', '1']);
    });

    it('replaces a filled slot when the new digit is typed without selecting', () => {
        render(<Harness initial="123456" />);

        // `maxLength` is gone, so the browser reports the old digit + the new
        // one; the control must keep the new digit rather than shift the code.
        fireEvent.change(slots()[2]!, { target: { value: '39' } });

        expect(slots().map((slot) => slot.value)).toEqual(['1', '2', '9', '4', '5', '6']);
    });

    it('clears the previous slot on Backspace from an empty slot', () => {
        render(<Harness initial="12" />);

        fireEvent.keyDown(slots()[2]!, { key: 'Backspace' });

        expect(slots().map((slot) => slot.value)).toEqual(['1', '', '', '', '', '']);
    });
});
