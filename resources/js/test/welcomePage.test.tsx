// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import Welcome from '@/Pages/Welcome';
import { a11yViolations } from '@/test/a11y';
import { pageProps } from '@/test/inertiaDouble';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

describe('welcome page', () => {
    beforeEach(() => {
        Object.assign(pageProps, {
            company: undefined,
            cookieConsent: {
                message: 'We use cookies to keep you signed in.',
                acceptLabel: 'Allow cookies',
                endpoint: '/cookie-consent',
            },
        });
        vi.stubGlobal('matchMedia', () => ({
            matches: true,
            addListener: () => {},
            addEventListener: () => {},
            removeEventListener: () => {},
        }));
        vi.stubGlobal(
            'IntersectionObserver',
            class {
                observe(): void {}
                unobserve(): void {}
                disconnect(): void {}
            },
        );
    });

    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
    });

    it('has no structural accessibility violations', async () => {
        const { container } = render(<Welcome />);

        expect(screen.getByRole('heading', { level: 1 })).toBeDefined();
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('shows no product screenshot until a current one exists', () => {
        const { container } = render(<Welcome />);

        expect(container.querySelector('img[src="/img/mockup.webp"]')).toBeNull();
    });

    it('says in text that the cookie policy page is not there yet', () => {
        render(<Welcome />);

        expect(screen.getByText('Cookie Policy (coming soon)')).toBeDefined();
    });
});
