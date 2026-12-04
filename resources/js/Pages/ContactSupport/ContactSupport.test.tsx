// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { a11yViolations } from '@/test/a11y';

const { props, patch, destroy } = vi.hoisted(() => ({
    props: {} as Record<string, unknown>,
    patch: vi.fn<(url: string, data: unknown) => void>(),
    destroy: vi.fn<(url: string) => void>(),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href }: { children?: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    router: { patch, delete: destroy, post: vi.fn<() => void>() },
    usePage: () => ({ props, url: '/contact-supports' }),
}));
vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ title, actions, children }: Record<string, ReactNode>) => (
        <main>
            <h1>{title}</h1>
            {actions}
            {children}
        </main>
    ),
}));
vi.mock('@/Modules/ContactSupport/hooks/useUnreadContacts', () => ({
    useRefreshUnreadContacts: () => () => undefined,
}));

import ContactSupportShow from './Show';

const contact = {
    uuid: '0192f0c0-0000-7000-8000-000000000002',
    full_name: 'Ada Lovelace',
    email: 'ada@example.com',
    phone: '+13055550100',
    subject: 'Roof leak',
    message: '<img src=x onerror=alert(1)>',
    is_read: false,
    sms_consent: false,
    sms_consent_at: null,
    sms_consent_source: null,
    consent_text_version: null,
    created_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

beforeEach(() => {
    Object.assign(props, { contact, canUpdate: true, canDelete: true, canRestore: false });
    patch.mockClear();
    destroy.mockClear();
});

afterEach(cleanup);

describe('ContactSupport/Show', () => {
    it('renders the visitor text as text', async () => {
        const { container } = render(<ContactSupportShow />);

        expect(screen.getByText(contact.message)).toBeTruthy();
        expect(container.querySelector('img')).toBeNull();
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('marks the message read only when asked', () => {
        render(<ContactSupportShow />);

        expect(patch).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Mark as read' }));

        expect(patch.mock.calls[0]?.[0]).toBe(`/contact-supports/${contact.uuid}/read`);
        expect(patch.mock.calls[0]?.[1]).toEqual({ read: true });
    });

    it('confirms before deleting', () => {
        render(<ContactSupportShow />);

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Delete message' }));
        expect(destroy.mock.calls[0]?.[0]).toBe(`/contact-supports/${contact.uuid}`);
    });
});
