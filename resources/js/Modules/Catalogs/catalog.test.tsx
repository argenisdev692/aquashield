// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, renderHook, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

const { requestJson, destroy } = vi.hoisted(() => ({
    requestJson: vi.fn<(url: string) => Promise<unknown>>(),
    destroy: vi.fn<(url: string) => void>(),
}));

vi.mock('@/lib/http', () => ({ requestJson }));
vi.mock('@inertiajs/react', () => ({
    Link: ({ children, href }: { children?: ReactNode; href: string }) => (
        <a href={href}>{children}</a>
    ),
    router: { delete: destroy, patch: vi.fn<() => void>() },
}));

import CatalogShow from './components/CatalogShow';
import {
    INSURANCE_COMPANIES,
    MORTGAGE_COMPANIES,
    TYPE_DAMAGES,
    type CatalogRecord,
} from './definitions';
import { useCatalogAvailability } from './hooks/useCatalogAvailability';
import { catalogForm, catalogSchema } from './schemas/catalog';

const record: CatalogRecord = {
    uuid: '0192f0c0-0000-7000-8000-000000000009',
    insurance_company_name: 'Openly',
    phone: '+18887354611',
    email: 'claims@example.com',
    website: 'javascript:alert(1)',
    address: null,
    created_by: null,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

describe('catalog schema', () => {
    it('requires the name and a source for a verified mortgage contact', () => {
        const form = { ...catalogForm(MORTGAGE_COMPANIES), verified_at: '2026-12-01' };
        const result = catalogSchema(MORTGAGE_COMPANIES).safeParse(form);

        expect(result.error?.issues.map((issue) => issue.path[0])).toEqual(
            expect.arrayContaining(['mortgage_company_name', 'verified_at']),
        );
    });

    it('takes a company email on any domain, as the server does', () => {
        const accepts = (email: string): boolean =>
            catalogSchema(INSURANCE_COMPANIES).safeParse({
                ...catalogForm(INSURANCE_COMPANIES),
                insurance_company_name: 'Openly',
                email,
            }).success;

        expect(['', 'claims@openly.com', 'mail.claims@kemper.com'].filter(accepts)).toHaveLength(3);
        expect(['claims', 'claims@', 'a b@openly.com'].filter(accepts)).toEqual([]);
    });

    it('refuses a link that is not http and defaults the severity', () => {
        const form = {
            ...catalogForm(INSURANCE_COMPANIES),
            insurance_company_name: 'Openly',
            website: 'javascript:alert(1)',
        };

        expect(catalogSchema(INSURANCE_COMPANIES).safeParse(form).success).toBe(false);
        expect(catalogForm(TYPE_DAMAGES).severity).toBe('low');
    });
});

describe('CatalogShow', () => {
    afterEach(cleanup);

    it('never links a non-http website and confirms before deleting', async () => {
        const { container } = render(
            <CatalogShow
                catalog={INSURANCE_COMPANIES}
                record={record}
                canUpdate
                canDelete
                canRestore={false}
            />,
        );

        expect(container.querySelector('a[href^="javascript:"]')).toBeNull();
        expect(await a11yViolations(container)).toEqual([]);

        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();
    });
});

describe('useCatalogAvailability', () => {
    beforeEach(() => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        requestJson.mockReset();
    });

    afterEach(() => {
        cleanup();
        vi.useRealTimers();
    });

    const wrapper = ({ children }: { children: ReactNode }) => (
        <QueryClientProvider client={new QueryClient()}>{children}</QueryClientProvider>
    );

    it('asks once for the settled name and reports a taken one', async () => {
        requestJson.mockResolvedValue({
            available: false,
            blocking: true,
            message: 'This name is already in use.',
        });
        const { result } = renderHook(
            () => useCatalogAvailability('insurance-companies', 'name', ' Openly ', 'uuid-1'),
            { wrapper },
        );

        await act(() => vi.advanceTimersByTimeAsync(400));
        await vi.waitFor(() => expect(result.current.state).toBe('taken'));

        expect(requestJson).toHaveBeenCalledTimes(1);
        expect(requestJson.mock.calls[0]?.[0]).toBe(
            '/insurance-companies/availability?field=name&value=Openly&ignore_uuid=uuid-1',
        );
    });

    it('does not ask about a half-typed phone', async () => {
        const { result } = renderHook(
            () => useCatalogAvailability('public-companies', 'phone', '888 735'),
            { wrapper },
        );

        await act(() => vi.advanceTimersByTimeAsync(400));

        expect(result.current.state).toBe('idle');
        expect(requestJson).not.toHaveBeenCalled();
    });
});
