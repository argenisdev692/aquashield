// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { a11yViolations } from '@/test/a11y';
import { groupedPrimaryNav } from '@/lib/navigation';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string;
        children: React.ReactNode;
        className?: string;
    }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
}));

import SidebarNav from './SidebarNav';

/**
 * The rail's sections are disclosures, so the tests cover the two things a
 * markup review cannot: a folded group is gone from the keyboard tree, and a
 * group the user opens is remembered instead of collapsing on the next visit.
 */
const PERMISSIONS = [
    'VIEW_ANY_LEAD',
    'VIEW_ANY_APPOINTMENT',
    'VIEW_ANY_AVAILABILITY_EXCEPTION',
    'VIEW_COMPANY_DATA',
    'VIEW_ANY_ROLE',
    'VIEW_ANY_PERMISSION',
    'VIEW_ANY_BACKUPS',
    'VIEW_ANY_ACTIVITY_LOGS',
] as const;

const CAPABILITIES = { manageStaff: true, manageAccess: true };

beforeEach(() => {
    localStorage.clear();
});

afterEach(() => {
    cleanup();
});

describe('SidebarNav sections', () => {
    it('folds every group that is not current and remembers the one the user opens', async () => {
        const { container, rerender } = render(
            <SidebarNav
                groups={groupedPrimaryNav([...PERMISSIONS], CAPABILITIES)}
                currentPath="/dashboard"
            />,
        );

        const sales = screen.getByRole('button', { name: 'Sales' });
        const administration = screen.getByRole('button', { name: 'Administration' });

        // Dashboard is a standalone row, so no group owns this route and every
        // section starts folded.
        expect(sales.getAttribute('aria-expanded')).toBe('false');
        expect(administration.getAttribute('aria-expanded')).toBe('false');
        expect(
            document.getElementById(administration.getAttribute('aria-controls') ?? ''),
        ).not.toBeNull();
        expect(screen.queryByRole('link', { name: 'Users' })).toBeNull();

        fireEvent.click(administration);

        expect(administration.getAttribute('aria-expanded')).toBe('true');
        expect(screen.getByRole('link', { name: 'Users' })).toBeTruthy();
        expect(JSON.parse(localStorage.getItem('aq:nav:sections') ?? '{}')).toEqual({
            Administration: true,
        });
        expect(await a11yViolations(container)).toEqual([]);

        // Leaving the section keeps it open: that is the user's choice. The
        // group that owns the new route opens alongside it.
        rerender(
            <SidebarNav
                groups={groupedPrimaryNav([...PERMISSIONS], CAPABILITIES)}
                currentPath="/leads"
            />,
        );

        expect(
            screen.getByRole('button', { name: 'Administration' }).getAttribute('aria-expanded'),
        ).toBe('true');
        expect(screen.getByRole('link', { name: 'Users' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Sales' }).getAttribute('aria-expanded')).toBe(
            'true',
        );
    });

    it('shows what is waiting on the row, or on the folded section that hides it', () => {
        const groups = groupedPrimaryNav(
            ['VIEW_ANY_LEAD', 'VIEW_ANY_CONTACT_SUPPORT'],
            CAPABILITIES,
        );
        render(
            <SidebarNav
                groups={groups}
                currentPath="/dashboard"
                badges={{ '/contact-supports': 3 }}
            />,
        );

        const sales = screen.getByRole('button', { name: /Sales/ });
        expect(sales.textContent).toContain('3 unread');

        fireEvent.click(sales);

        expect(sales.textContent).not.toContain('3 unread');
        expect(screen.getByRole('link', { name: /Contact inbox/ }).textContent).toContain(
            '3 unread',
        );
    });

    it('starts the Claims group open, and remembers that the user folded it', () => {
        const groups = groupedPrimaryNav(['VIEW_ANY_CLAIM', 'VIEW_ANY_CUSTOMER']);
        render(<SidebarNav groups={groups} currentPath="/dashboard" />);

        const claims = screen.getByRole('button', { name: 'Claims' });
        expect(claims.getAttribute('aria-expanded')).toBe('true');
        expect(screen.getByRole('link', { name: 'Customers' })).toBeTruthy();

        fireEvent.click(claims);

        expect(claims.getAttribute('aria-expanded')).toBe('false');
        expect(JSON.parse(localStorage.getItem('aq:nav:sections') ?? '{}')).toMatchObject({
            Claims: false,
        });
    });

    it('indents the rows of a section under its heading, but not on the icon rail', () => {
        const groups = groupedPrimaryNav(['VIEW_ANY_CLAIM', 'VIEW_ANY_CUSTOMER']);
        const { rerender } = render(<SidebarNav groups={groups} currentPath="/dashboard" />);
        const list = () => screen.getByRole('link', { name: 'Customers' }).closest('ul');
        const claims = screen.getByRole('button', { name: 'Claims' });

        // The section store outlives a test, so an earlier one may have folded it.
        if (claims.getAttribute('aria-expanded') === 'false') {
            fireEvent.click(claims);
        }

        expect(list()?.classList.contains('aq-rail-submenu')).toBe(true);
        expect(
            screen
                .getByRole('link', { name: 'Dashboard' })
                .closest('ul')
                ?.classList.contains('aq-rail-submenu'),
        ).toBe(false);

        rerender(<SidebarNav groups={groups} currentPath="/dashboard" collapsed />);

        expect(list()?.classList.contains('aq-rail-submenu')).toBe(false);
    });

    it('keeps every destination reachable when the rail collapses to icons', () => {
        render(
            <SidebarNav
                groups={groupedPrimaryNav([...PERMISSIONS], CAPABILITIES)}
                currentPath="/dashboard"
                collapsed
            />,
        );

        // No arrow in a 72px column: the heading is screen-reader text and the
        // rows render unconditionally.
        expect(screen.queryByRole('button', { name: 'Sales' })).toBeNull();
        expect(screen.getByRole('link', { name: 'Users' })).toBeTruthy();
    });
});
