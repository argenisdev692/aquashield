// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { PasskeyError } from '@/Modules/Auth/hooks/usePasskeys';
import { a11yViolations } from '@/test/a11y';
import PasskeySection from './PasskeySection';

const passkey: App.Data.Auth.PasskeyData = {
    id: 1,
    name: 'Work laptop',
    authenticator: null,
    created_at: '2026-12-01T10:00:00+00:00',
    last_used_at: null,
};

type Props = ComponentProps<typeof PasskeySection>;

const mount = (overrides: Partial<Props> = {}) =>
    render(
        <PasskeySection
            passkeys={[passkey]}
            supported
            adding={false}
            removingId={null}
            onAdd={vi.fn<Props['onAdd']>(async () => {})}
            onRemove={vi.fn<Props['onRemove']>(async () => {})}
            onConfirmPassword={vi.fn<Props['onConfirmPassword']>(async () => {})}
            onConfirmWithPasskey={vi.fn<Props['onConfirmWithPasskey']>(async () => {})}
            {...overrides}
        />,
    );

const addPasskey = async (name: string): Promise<HTMLElement> => {
    fireEvent.click(screen.getByRole('button', { name: 'Add a passkey' }));
    const dialog = screen.getByRole('dialog');

    fireEvent.change(within(dialog).getByLabelText(/^Passkey name/), { target: { value: name } });
    await act(async () => {
        fireEvent.click(within(dialog).getByRole('button', { name: 'Create passkey' }));
    });

    return dialog;
};

afterEach(cleanup);

describe('PasskeySection', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = mount();

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('shows a failed enrolment inside the dialog that is in front', async () => {
        mount({
            onAdd: async () => {
                throw new PasskeyError('This device already has a passkey.', 'validation');
            },
        });

        const dialog = await addPasskey('Phone');

        expect(within(dialog).getByRole('alert').textContent).toBe(
            'This device already has a passkey.',
        );
    });

    it('puts a refused name on the name field', async () => {
        mount({
            onAdd: async () => {
                throw new PasskeyError('That name is taken.', 'validation', {
                    name: 'That name is taken.',
                });
            },
        });

        const dialog = await addPasskey('Phone');
        const field = within(dialog).getByLabelText(/^Passkey name/);

        expect(field.getAttribute('aria-invalid')).toBe('true');
        expect(within(dialog).getAllByText('That name is taken.').length).toBeGreaterThan(0);
    });

    it('shows a failed removal inside the confirmation dialog', async () => {
        mount({
            onRemove: async () => {
                throw new PasskeyError('The passkey could not be removed.');
            },
        });

        fireEvent.click(screen.getByRole('button', { name: 'Remove' }));
        const dialog = screen.getByRole('dialog');
        await act(async () => {
            fireEvent.click(within(dialog).getByRole('button', { name: 'Remove passkey' }));
        });

        expect(within(dialog).getByRole('alert').textContent).toBe(
            'The passkey could not be removed.',
        );
    });
});
