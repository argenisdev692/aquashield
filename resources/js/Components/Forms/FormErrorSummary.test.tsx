// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen, within } from '@testing-library/react';
import FormErrorSummary from './FormErrorSummary';

/**
 * The same sentence must never be on screen twice: a field that shows its own
 * inline error is listed by label only, and the summary keeps the text only for
 * an error no field can show (a server `starts_at`, `message`, ...).
 */

afterEach(cleanup);

const NAME_ERROR = 'The name is required';
const SLOT_ERROR = 'An appointment cannot be scheduled in the past.';

function Harness({
    errors,
    submitAttempts = 0,
    inlineName = true,
}: {
    errors: Record<string, string | undefined>;
    submitAttempts?: number;
    inlineName?: boolean;
}) {
    return (
        <form>
            <FormErrorSummary
                errors={errors}
                labels={{ name: 'Name' }}
                submitAttempts={submitAttempts}
            />
            <label htmlFor="name">Name</label>
            <input
                id="name"
                name="name"
                aria-invalid={errors.name !== undefined && inlineName ? true : undefined}
            />
            {inlineName && errors.name !== undefined ? <p>{errors.name}</p> : null}
        </form>
    );
}

describe('FormErrorSummary', () => {
    it('prints a field message once: the inline one, not the summary', () => {
        render(<Harness errors={{ name: NAME_ERROR }} />);

        expect(screen.getAllByText(NAME_ERROR)).toHaveLength(1);

        const summary = screen.getByRole('alert');

        expect(within(summary).getByRole('button', { name: 'Name' })).toBeTruthy();
        expect(within(summary).queryByText(NAME_ERROR)).toBeNull();
    });

    it('keeps the message for an error no field can show', () => {
        render(<Harness errors={{ starts_at: SLOT_ERROR }} />);

        const summary = screen.getByRole('alert');

        expect(within(summary).getByText(/An appointment cannot be scheduled/)).toBeTruthy();
        expect(screen.getAllByText(SLOT_ERROR)).toHaveLength(1);
    });

    it('falls back to printing the message when the field is not flagged inline', () => {
        render(<Harness errors={{ name: NAME_ERROR }} inlineName={false} />);

        // Repetition is the safe failure: silence would hide the error entirely.
        expect(screen.getAllByText(NAME_ERROR)).toHaveLength(1);
        expect(within(screen.getByRole('alert')).getByText(/The name is required/)).toBeTruthy();
    });

    it('focuses itself when a server error arrives after a clean submit', () => {
        const { rerender } = render(<Harness errors={{}} submitAttempts={0} />);

        expect(screen.queryByRole('alert')).toBeNull();

        // Submit: client validation passes, the request is in flight.
        rerender(<Harness errors={{}} submitAttempts={1} />);
        // The 422 comes back.
        rerender(<Harness errors={{ starts_at: SLOT_ERROR }} submitAttempts={1} />);

        expect(document.activeElement).toBe(screen.getByRole('alert'));
    });

    it('does not steal focus from a field the user is typing in', () => {
        const { rerender } = render(<Harness errors={{}} submitAttempts={1} />);

        screen.getByLabelText('Name').focus();
        rerender(<Harness errors={{ starts_at: SLOT_ERROR }} submitAttempts={1} />);

        expect(document.activeElement).toBe(screen.getByLabelText('Name'));
    });
});
