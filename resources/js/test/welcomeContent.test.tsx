// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import WelcomeBrandMoment from '@/Components/WelcomeBrandMoment';
import WelcomeFooter from '@/Components/WelcomeFooter';
import WelcomeHero from '@/Components/WelcomeHero';
import WelcomePaths from '@/Components/WelcomePaths';
import WelcomeWhy from '@/Components/WelcomeWhy';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

const company: Modules.CompanyData.Data.CompanyBrandingDto = {
    name: 'AquaShield Restoration USA',
    description: null,
    url: null,
    logo_url: '/img/logo.webp',
    logo_white_url: '/img/logo-white.webp',
    mark_url: '/img/logo-mark.webp',
    address: null,
    address_2: null,
    zip_code: null,
    city: null,
    state: null,
    country: null,
    country_code: null,
    phone: '+12815550100',
    support_email: null,
    latitude: null,
    longitude: null,
    socials: {
        facebook: 'https://www.facebook.com/from-company-data',
        instagram: null,
        linkedin: null,
        twitter: null,
        tiktok: null,
    },
};

const hrefOf = (name: RegExp): string | null =>
    screen.getByRole('link', { name }).getAttribute('href');

describe('welcome content', () => {
    beforeEach(() => {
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

    it('takes the footer phone and profiles from Company Data', () => {
        render(<WelcomeFooter company={company} />);

        expect(hrefOf(/^Dispatch line: \(281\) 555-0100$/)).toBe('tel:+12815550100');
        expect(hrefOf(/^Facebook/)).toBe('https://www.facebook.com/from-company-data');
        expect(hrefOf(/^Instagram/)).toBe('https://www.instagram.com/aquashieldrestorationusa/');
    });

    it('keeps a working dispatch line when Company Data has none', () => {
        render(<WelcomeFooter />);

        expect(hrefOf(/^Dispatch line: \(713\) 587-6423$/)).toBe('tel:+17135876423');
    });

    it('sends each card to the screen it names', () => {
        render(<WelcomePaths />);

        expect(screen.getAllByRole('link').map((link) => link.getAttribute('href'))).toEqual([
            '/leads/board',
            '/appointments',
            '/customers',
            '/claims',
        ]);
    });

    /* The app has no invoicing, work-order, revenue, on-call or payout screen. */
    it('does not advertise features the workspace does not have', () => {
        const { container } = render(
            <>
                <WelcomeHero />
                <WelcomeWhy />
                <WelcomeBrandMoment />
                <WelcomePaths />
            </>,
        );

        expect(container.textContent).not.toMatch(
            /invoic|work orders?|revenue|outstanding balance|on-call|crews today|payout/i,
        );
    });
});
