// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { PasswordConfirmationRequiredError } from '@/lib/http';
import { a11yViolations } from '@/test/a11y';

const requestJson = vi.hoisted(() => vi.fn<(path: string) => Promise<unknown>>());

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    requestJson,
}));
vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

import SecuritySection from './SecuritySection';

const SECRET = 'JBSWY3DPEHPK3PXP';

/* Enrolment started and not yet confirmed: the state that shows the QR code. */
const mount = () =>
    render(
        <QueryClientProvider client={new QueryClient()}>
            <SecuritySection enabled confirmed={false} passkeysCount={0} />
        </QueryClientProvider>,
    );

const respond = (path: string): Promise<unknown> =>
    Promise.resolve(
        path === '/user/two-factor-secret-key'
            ? { secretKey: SECRET }
            : { svg: '<svg xmlns="http://www.w3.org/2000/svg"/>' },
    );

const press = async (name: string): Promise<void> => {
    await act(async () => {
        fireEvent.click(screen.getByRole('button', { name }));
    });
};

beforeEach(() => {
    requestJson.mockImplementation(respond);
});

afterEach(() => {
    cleanup();
    requestJson.mockReset();
});

describe('SecuritySection enrolment', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = mount();

        await waitFor(() => expect(screen.getByRole('img', { name: /QR code/ })).toBeTruthy());
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('offers the setup key as text, on request only', async () => {
        mount();

        expect(screen.queryByText(SECRET)).toBeNull();

        await press('Can’t scan? Show setup key');
        await waitFor(() => expect(screen.getByText(SECRET)).toBeTruthy());

        await press('Hide setup key');
        expect(screen.queryByText(SECRET)).toBeNull();
    });

    it('asks for the password when the setup key is gated', async () => {
        requestJson.mockImplementation((path: string) =>
            path === '/user/two-factor-secret-key'
                ? Promise.reject(new PasswordConfirmationRequiredError())
                : respond(path),
        );
        mount();

        await press('Can’t scan? Show setup key');

        await waitFor(() =>
            expect(screen.getByRole('dialog', { name: 'Confirm it is you' })).toBeTruthy(),
        );
    });
});
