// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import { pageProps, submitted } from '@/test/inertiaDouble';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));
vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ title, children }: { title: string; children: ReactNode }) => (
        <main>
            <h1>{title}</h1>
            {children}
        </main>
    ),
}));

import Profile from './Profile';

const user: App.Data.Auth.UserData = {
    uuid: '0192f0c0-0000-7000-8000-000000000001',
    first_name: 'Ada',
    last_name: 'Lovelace',
    name: 'Ada Lovelace',
    username: 'ada',
    email: 'ada@example.com',
    email_verified: true,
    phone: null,
    date_of_birth: null,
    address: null,
    address_2: null,
    zip_code: null,
    city: null,
    state: null,
    country: null,
    gender: null,
    profile_photo_url: null,
    latitude: null,
    longitude: null,
    terms_and_conditions: true,
    two_factor_enabled: false,
    permissions: [],
};

beforeEach(() => {
    Object.assign(pageProps, {
        user,
        googleMapsApiKey: '',
        twoFactorEnabled: false,
        twoFactorConfirmed: false,
        passkeys: [],
        passkeysCount: 0,
    });
    submitted.mockClear();
    window.location.hash = '#password';
});

afterEach(() => {
    cleanup();
    window.location.hash = '';
});

describe('Settings/Profile', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(<Profile />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('explains a throttled password change on the form', () => {
        render(<Profile />);
        const fill = (label: RegExp, value: string): void => {
            fireEvent.change(screen.getByLabelText(label, { selector: 'input' }), {
                target: { value },
            });
        };

        fill(/^Current password/, 'old-secret-1');
        fill(/^New password/, 'new-secret-1');
        fill(/^Confirm new password/, 'new-secret-1');
        fireEvent.click(screen.getByRole('button', { name: 'Update password' }));

        expect(submitted.mock.lastCall?.[0]).toBe('/user/password');
        act(() => {
            submitted.mock.lastCall?.[2]?.onHttpException?.({ status: 429 });
        });

        expect(screen.getByRole('alert').textContent).toBe(
            'Too many attempts. Wait a minute and try again.',
        );
    });
});
