// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CookieConsentBanner from '@/Components/CookieConsentBanner';
import WelcomeHeader from '@/Components/WelcomeHeader';
import AuthLayout from '@/Layouts/AuthLayout';
import { a11yViolations } from '@/test/a11y';
import { pageProps } from '@/test/inertiaDouble';

/* Every cookie write fails here, so the banner has to explain itself. */
vi.mock('@inertiajs/react', async () => ({
    ...(await import('@/test/inertiaDouble')),
    useHttp: () => ({
        processing: false,
        post: (_url: string, options: { onNetworkError: () => void }) => {
            options.onNetworkError();

            return Promise.reject(new Error('offline'));
        },
    }),
}));

const banner = () => screen.getByRole('region', { name: 'Cookie consent' });

describe('guest shell', () => {
    beforeEach(() => {
        Object.assign(pageProps, {
            authIdle: null,
            cookieConsent: {
                message: 'We use cookies to keep you signed in.',
                acceptLabel: 'Allow cookies',
                endpoint: '/cookie-consent',
            },
        });
        vi.stubGlobal('matchMedia', () => ({ matches: true }));
    });

    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
    });

    it('names the cookie region and raises a failed save as an alert', () => {
        render(<CookieConsentBanner />);

        expect(banner()).toBeDefined();
        fireEvent.click(screen.getByRole('button', { name: 'Allow cookies' }));
        expect(screen.getByRole('alert').textContent).toContain('could not save');
    });

    it('keeps the footer and the cookie region outside the auth main landmark', async () => {
        const { container } = render(
            <AuthLayout title="Sign in">
                <p>form</p>
            </AuthLayout>,
        );
        const main = screen.getByRole('main');

        expect(main.id).toBe('main');
        expect(main.contains(screen.getByRole('contentinfo'))).toBe(false);
        expect(main.contains(banner())).toBe(false);
        expect(container.querySelector('[data-consent-clearance]')?.contains(main)).toBe(true);
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('sends the header Workspace link to the section, clear of the fixed bar', () => {
        const { container } = render(<WelcomeHeader />);

        expect(screen.getByRole('link', { name: 'Workspace' }).getAttribute('href')).toBe(
            '#workspace',
        );
        expect(container.querySelector('header')?.hasAttribute('data-fixed-header')).toBe(true);
    });
});
