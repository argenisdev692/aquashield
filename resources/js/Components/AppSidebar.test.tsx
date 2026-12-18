// @vitest-environment jsdom
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { a11yViolations } from '@/test/a11y';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));
vi.mock('@/lib/auth', () => ({ useLogout: () => () => undefined }));
vi.mock('@/Modules/ContactSupport/hooks/useUnreadContacts', () => ({
    useUnreadContacts: () => ({ count: 0 }),
}));

import AppSidebar from './AppSidebar';

const sidebar = () => (
    <AppSidebar open={false} onOpenChange={() => undefined} currentPath="/dashboard" panelId="p" />
);

beforeAll(() => {
    window.matchMedia = vi.fn<(query: string) => MediaQueryList>().mockImplementation(
        (query) =>
            ({
                matches: query.includes('64rem'),
                addEventListener: () => undefined,
                removeEventListener: () => undefined,
            }) as unknown as MediaQueryList,
    );
});

afterEach(cleanup);

describe('AppSidebar', () => {
    it('keeps focus on the toggle through a collapse and an expand', () => {
        render(sidebar());

        for (const [pressed, next] of [
            ['Collapse navigation', 'Expand navigation'],
            ['Expand navigation', 'Collapse navigation'],
        ] as const) {
            const toggle = screen.getByRole('button', { name: pressed });
            toggle.focus();
            fireEvent.click(toggle);

            expect(document.activeElement).toBe(screen.getByRole('button', { name: next }));
        }
    });

    it('keeps the rail scrolled where it was when a visit rebuilds the shell', () => {
        const scroller = (): HTMLElement => {
            const parent = screen.getByRole('navigation', { name: 'Primary' }).parentElement;

            if (parent === null) {
                throw new Error('The rail has no scroll container.');
            }

            return parent;
        };

        render(sidebar());
        scroller().scrollTop = 120;
        fireEvent.scroll(scroller());
        cleanup();
        render(sidebar());

        expect(scroller().scrollTop).toBe(120);
    });

    it('has no structural accessibility violations', async () => {
        const { container } = render(sidebar());

        expect(await a11yViolations(container)).toEqual([]);
    });
});
