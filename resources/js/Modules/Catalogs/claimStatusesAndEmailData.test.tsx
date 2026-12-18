// @vitest-environment jsdom
/**
 * Claim statuses and email data: what the two add to the shared catalogue
 * screens (a colour value, and an email address as the unique name).
 */
import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, renderHook, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { visiblePrimaryNav } from '@/lib/navigation';
import { a11yViolations } from '@/test/a11y';

type RequestOptions = { signal?: AbortSignal };

const { requestJson, formPost, page } = vi.hoisted(() => ({
    requestJson: vi.fn<(url: string, options: RequestOptions) => Promise<unknown>>(),
    formPost: vi.fn<(url: string) => void>(),
    page: { url: '/claim-statuses', props: { errors: {} } },
}));

vi.mock('@/lib/http', () => ({ requestJson }));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        Link: ({ children, href, ...props }: { children?: ReactNode; href: string }) => (
            <a href={href} {...props}>
                {children}
            </a>
        ),
        usePage: () => page,
        router: {
            delete: vi.fn<() => void>(),
            patch: vi.fn<() => void>(),
            post: vi.fn<() => void>(),
            visit: vi.fn<() => void>(),
            reload: vi.fn<() => void>(),
            on: () => () => undefined,
        },
        useForm: <T extends Record<string, string>>(initial: T) => {
            const [data, setData] = useState(initial);

            return {
                data,
                setData: (update: (previous: T) => T) => setData(update),
                errors: {},
                clearErrors: () => undefined,
                processing: false,
                isDirty: JSON.stringify(data) !== JSON.stringify(initial),
                post: formPost,
                put: vi.fn<() => void>(),
            };
        },
    };
});

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ title, children }: { title: string; children: ReactNode }) => (
        <main>
            <h1>{title}</h1>
            {children}
        </main>
    ),
}));

import ClaimStatusesCreate from '@/pages/ClaimStatuses/Create';
import ClaimStatusesEdit from '@/pages/ClaimStatuses/Edit';
import ClaimStatusesIndex from '@/pages/ClaimStatuses/Index';
import ClaimStatusesShow from '@/pages/ClaimStatuses/Show';
import EmailDataCreate from '@/pages/EmailData/Create';
import EmailDataEdit from '@/pages/EmailData/Edit';
import EmailDataIndex from '@/pages/EmailData/Index';
import EmailDataShow from '@/pages/EmailData/Show';
import { formatHexInput, readableInk, relativeLuminance } from '@/lib/color';
import { CLAIM_STATUSES, EMAIL_DATA } from './definitions';
import { useCatalogAvailability } from './hooks/useCatalogAvailability';
import { catalogForm, catalogSchema } from './schemas/catalog';

const status: Modules.ClaimStatuses.Data.ClaimStatusData = {
    uuid: '0192f0c0-0000-7000-8000-000000000011',
    claim_status_name: 'Under Appeal',
    background_color: '#8250E6',
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const mailbox: Modules.EmailData.Data.EmailDataData = {
    uuid: '0192f0c0-0000-7000-8000-000000000012',
    email: 'info@aquashieldrestorationusa.com',
    phone: '+17135876423',
    type: 'Info',
    description: 'General information',
    created_by: null,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const abilities = {
    canCreate: true,
    canView: true,
    canUpdate: true,
    canDelete: true,
    canRestore: true,
    canBulkDelete: true,
    canBulkRestore: true,
};

const detailAbilities = { canUpdate: true, canDelete: true, canRestore: false };

const pageOf = <T,>(data: T[]) => ({ data, current_page: 1, per_page: 15, total: data.length });

const filters = (sort: string) => ({
    search: null,
    trashed: false,
    sort,
    page: 1,
    perPage: 15,
});

const statusIndex = (
    <ClaimStatusesIndex
        claimStatuses={pageOf([
            status,
            { ...status, uuid: 'other', claim_status_name: 'New', background_color: null },
        ])}
        filters={filters('claim_status_name')}
        {...abilities}
    />
);

const emailIndex = (
    <EmailDataIndex emailRecords={pageOf([mailbox])} filters={filters('email')} {...abilities} />
);

/** A fresh client per test, stable across its re-renders. */
const withQueryClient = () => {
    const client = new QueryClient();

    return ({ children }: { children: ReactNode }) => (
        <QueryClientProvider client={client}>{children}</QueryClientProvider>
    );
};

const renderForm = (form: ReactNode) => render(form, { wrapper: withQueryClient() });

const textbox = (name: RegExp): HTMLInputElement =>
    screen.getByRole('textbox', { name }) as HTMLInputElement;

const type = (field: HTMLInputElement, value: string): void => {
    fireEvent.change(field, { target: { value } });
};

beforeEach(() => {
    vi.clearAllMocks();
    requestJson.mockResolvedValue({ available: true, blocking: false, message: 'Available.' });
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
});

describe('claim status and email data schemas', () => {
    const accepts = (catalog: typeof CLAIM_STATUSES, patch: Record<string, string>): boolean =>
        catalogSchema(catalog).safeParse({ ...catalogForm(catalog), ...patch }).success;

    it('accepts an empty or #RRGGBB colour and starts a new status without one', () => {
        const named = { claim_status_name: 'Paid' };
        const colour = (background_color: string): boolean =>
            accepts(CLAIM_STATUSES, { ...named, background_color });

        expect(catalogForm(CLAIM_STATUSES).background_color).toBe('');
        expect([colour(''), colour('#2563EB'), colour('#2563eb')]).toEqual([true, true, true]);
        expect(['#FFF', '2563EB', '#GGGGGG', '#2563EB0', 'blue'].filter(colour)).toEqual([]);
    });

    it('takes a company address on any domain and refuses what is not an address', () => {
        const email = (value: string): boolean => accepts(EMAIL_DATA, { email: value });

        expect(email('claims@aquashield-partners.io')).toBe(true);
        expect(['', 'info', 'info@', 'a b@example.com'].filter(email)).toEqual([]);
    });

    it('mirrors the type and phone bounds', () => {
        const valid = { email: 'info@example.com' };

        expect(accepts(EMAIL_DATA, { ...valid, type: 'x'.repeat(51) })).toBe(false);
        expect(accepts(EMAIL_DATA, { ...valid, phone: '123' })).toBe(false);
    });
});

describe('record colour rules', () => {
    it('shapes typed and pasted text into upper-case #RRGGBB', () => {
        expect(formatHexInput('2563eb')).toBe('#2563EB');
        expect(formatHexInput(' #25-63eb99')).toBe('#2563EB');
        expect([formatHexInput('#'), formatHexInput('')]).toEqual(['#', '']);
    });

    it('keeps the label at 4.5:1 or better on any fill', () => {
        const steps = Array.from({ length: 18 }, (_, index) =>
            (index * 15).toString(16).padStart(2, '0'),
        );
        let worst = Number.POSITIVE_INFINITY;

        for (const red of steps) {
            for (const green of steps) {
                for (const blue of steps) {
                    const hex = `#${red}${green}${blue}`;
                    const luminance = relativeLuminance(hex);
                    const ratio =
                        readableInk(hex) === 'light'
                            ? 1.05 / (luminance + 0.05)
                            : (luminance + 0.05) / 0.05;
                    worst = Math.min(worst, ratio);
                }
            }
        }

        expect(worst).toBeGreaterThanOrEqual(4.5);
    });
});

describe('list and detail pages', () => {
    it.each([
        ['claim status list', statusIndex],
        ['email list', emailIndex],
        [
            'claim status detail',
            <ClaimStatusesShow key="s" claimStatus={{ data: status }} {...detailAbilities} />,
        ],
        [
            'email detail',
            <EmailDataShow key="e" emailRecord={{ data: mailbox }} {...detailAbilities} />,
        ],
    ])('%s has no structural accessibility violations', async (_name, element) => {
        const { container } = render(element);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('writes the colour as text and says when there is none', () => {
        const { container } = render(statusIndex);

        expect(screen.getByText('#8250E6')).toBeTruthy();
        expect(container.textContent).toContain('Not set');
    });

    it('links the address on its detail page', () => {
        render(<EmailDataShow emailRecord={{ data: mailbox }} {...detailAbilities} />);

        expect(screen.getByRole('link', { name: mailbox.email }).getAttribute('href')).toBe(
            `mailto:${mailbox.email}`,
        );
    });
});

describe('form pages', () => {
    it.each([
        ['claim status create', <ClaimStatusesCreate key="a" />],
        ['claim status edit', <ClaimStatusesEdit key="b" claimStatus={{ data: status }} />],
        ['email create', <EmailDataCreate key="c" />],
        ['email edit', <EmailDataEdit key="d" emailRecord={{ data: mailbox }} />],
    ])('%s has no structural accessibility violations', async (_name, element) => {
        const { container } = renderForm(element);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('sets the colour by typing, by preset and clears it', () => {
        renderForm(<ClaimStatusesCreate />);
        const colour = textbox(/^Background color/);
        const pressed = (name: string): string | null =>
            screen.getByRole('button', { name }).getAttribute('aria-pressed');

        type(colour, '2563eb');
        expect(colour.value).toBe('#2563EB');
        expect(pressed('Blue')).toBe('true');

        fireEvent.click(screen.getByRole('button', { name: 'Red' }));
        expect(colour.value).toBe('#D61F4A');
        expect([pressed('Red'), pressed('Blue')]).toEqual(['true', 'false']);

        fireEvent.click(screen.getByRole('button', { name: 'No color' }));
        expect(colour.value).toBe('');
    });

    it('refuses a short colour before posting and posts a valid status', () => {
        renderForm(<ClaimStatusesCreate />);
        const submit = (): void => {
            fireEvent.submit(document.querySelector('form') as HTMLFormElement);
        };

        type(textbox(/^Status name/), 'Paid');
        type(textbox(/^Background color/), '#25');
        submit();
        expect(formPost).not.toHaveBeenCalled();

        type(textbox(/^Background color/), '#067A5B');
        submit();
        expect(formPost.mock.calls[0]?.[0]).toBe('/claim-statuses');
    });

    it('asks about an address only once it is complete', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        renderForm(<EmailDataCreate />);
        const email = textbox(/^Email address/);

        expect([email.type, email.autocomplete]).toEqual(['email', 'off']);

        type(email, 'info@');
        await act(() => vi.advanceTimersByTimeAsync(400));
        expect(requestJson).not.toHaveBeenCalled();

        type(email, 'info@example.com');
        await act(() => vi.advanceTimersByTimeAsync(400));
        expect(requestJson.mock.calls[0]?.[0]).toBe(
            '/email-data/availability?field=name&value=info%40example.com',
        );
    });

    it('ties the shared-phone message to the phone input', () => {
        renderForm(<EmailDataEdit emailRecord={{ data: mailbox }} />);
        const phone = document.querySelector('input[name="phone"]') as HTMLInputElement;
        const described = (phone.getAttribute('aria-describedby') ?? '')
            .split(' ')
            .map((id) => document.getElementById(id));

        expect(described.some((node) => node?.getAttribute('aria-live') === 'polite')).toBe(true);
    });
});

describe('availability under fast typing', () => {
    it('aborts the superseded request and never shows its late answer', async () => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
        const requests: { signal?: AbortSignal; answer: (message: string) => void }[] = [];
        requestJson.mockImplementation(
            (_url, { signal }) =>
                new Promise((resolve) => {
                    requests.push({
                        signal,
                        answer: (message) => resolve({ available: false, blocking: true, message }),
                    });
                }),
        );

        const { result, rerender } = renderHook(
            ({ value }) => useCatalogAvailability('claim-statuses', 'name', value),
            { initialProps: { value: 'Paid' }, wrapper: withQueryClient() },
        );
        await act(() => vi.advanceTimersByTimeAsync(400));

        rerender({ value: 'Closed' });
        await act(() => vi.advanceTimersByTimeAsync(400));
        expect(requests).toHaveLength(2);
        expect(requests[0]?.signal?.aborted).toBe(true);

        await act(async () => {
            requests[1]?.answer('second');
            requests[0]?.answer('first, late');
            await vi.advanceTimersByTimeAsync(0);
        });

        await vi.waitFor(() => expect(result.current.message).toBe('second'));
    });
});

describe('catalog navigation', () => {
    it('shows each destination only with its view permission', () => {
        const hrefs = (permissions: string[]): string[] =>
            visiblePrimaryNav(permissions)
                .map((item) => item.href)
                .filter((href) => href === '/claim-statuses' || href === '/email-data');

        expect(hrefs([])).toEqual([]);
        expect(hrefs(['VIEW_ANY_CLAIM_STATU'])).toEqual(['/claim-statuses']);
        expect(hrefs(['VIEW_ANY_EMAIL_DATA'])).toEqual(['/email-data']);
    });
});
