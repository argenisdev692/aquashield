// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { a11yViolations } from '@/test/a11y';

const { logout, location } = vi.hoisted(() => ({
    logout: vi.fn<() => void>(),
    location: { url: '/dashboard' },
}));

vi.mock('@inertiajs/react', () => ({
    Link: ({ children, ...props }: { children: ReactNode; href: string }) => (
        <a {...props}>{children}</a>
    ),
    usePage: () => ({
        url: location.url,
        props: { user: { name: 'Ada Lovelace', email: 'ada@example.com' } },
    }),
}));
vi.mock('@/lib/auth', () => ({ useLogout: () => logout }));

import SidebarAccountFooter from './SidebarAccountFooter';

beforeEach(() => {
    logout.mockClear();
    location.url = '/dashboard';
});

afterEach(cleanup);

describe('SidebarAccountFooter', () => {
    it.each([false, true])(
        'links to settings and offers sign out beside it (collapsed: %s)',
        async (collapsed) => {
            const { container } = render(<SidebarAccountFooter collapsed={collapsed} />);

            expect(screen.getByRole('link').getAttribute('href')).toBe('/settings/profile');
            expect(await a11yViolations(container)).toEqual([]);
            fireEvent.click(screen.getByRole('button', { name: 'Sign out' }));

            // Asked first: one click alone does not end the session.
            const dialog = await screen.findByRole('dialog', { name: 'Sign out?' });
            expect(logout).not.toHaveBeenCalled();

            fireEvent.click(within(dialog).getByRole('button', { name: 'Sign out' }));

            expect(logout).toHaveBeenCalledTimes(1);
        },
    );

    it('marks itself as the current page on settings only', () => {
        const first = render(<SidebarAccountFooter />);
        expect(screen.getByRole('link').getAttribute('aria-current')).toBeNull();
        first.unmount();

        location.url = '/settings/profile?tab=security';
        render(<SidebarAccountFooter collapsed />);

        expect(screen.getByRole('link').getAttribute('aria-current')).toBe('page');
    });

    it('stays signed in when the question is dismissed', async () => {
        render(<SidebarAccountFooter />);
        fireEvent.click(screen.getByRole('button', { name: 'Sign out' }));
        const dialog = await screen.findByRole('dialog');

        fireEvent.click(within(dialog).getByRole('button', { name: 'Cancel' }));

        expect(logout).not.toHaveBeenCalled();
        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    });
});
