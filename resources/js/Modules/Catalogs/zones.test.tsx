// @vitest-environment jsdom
/**
 * The Zones screens, which also exercise the behaviour every catalogue shares:
 * focus after a write, interrupted writes and rejected saves.
 */
import type { ReactNode } from 'react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { INTERRUPTED_COPY } from '@/lib/inertia-errors';
import { a11yViolations } from '@/test/a11y';

type VisitOptions = {
    onSuccess?: () => void;
    onCancel?: () => void;
    onFinish?: () => void;
    onHttpException?: (response: { status: number }) => void;
};

type Write = (url: string, data: unknown, options: VisitOptions) => void;

const { destroy, patch, formPost, formPut, formStore, page } = vi.hoisted(() => {
    // The server's side of a form. A subscribable store, so a change re-renders
    // the way Inertia's own state does, even through memoised parents.
    let state = { processing: false, errors: {} as Record<string, string> };
    const listeners = new Set<() => void>();

    return {
        destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
        patch: vi.fn<Write>(),
        formPost: vi.fn<(url: string, options: VisitOptions) => void>(),
        formPut: vi.fn<(url: string, options: VisitOptions) => void>(),
        formStore: {
            get: () => state,
            set: (patch: Partial<typeof state>) => {
                state = { ...state, ...patch };
                listeners.forEach((listener) => listener());
            },
            subscribe: (listener: () => void) => {
                listeners.add(listener);

                return () => void listeners.delete(listener);
            },
        },
        page: { url: '/zones', props: { errors: {} as Record<string, string> } },
    };
});

vi.mock('@/lib/http', () => ({ requestJson: vi.fn<() => Promise<unknown>>() }));

vi.mock('@inertiajs/react', async () => {
    const { useState, useSyncExternalStore } = await import('react');

    return {
        Head: () => null,
        Link: ({ children, href, ...props }: { children?: ReactNode; href: string }) => (
            <a href={href} {...props}>
                {children}
            </a>
        ),
        usePage: () => page,
        router: {
            delete: destroy,
            patch,
            post: vi.fn<Write>(),
            visit: vi.fn<() => void>(),
            reload: vi.fn<() => void>(),
            on: () => () => undefined,
        },
        useForm: <T extends Record<string, string>>(initial: T) => {
            const [data, setData] = useState(initial);
            const server = useSyncExternalStore(formStore.subscribe, formStore.get);

            return {
                data,
                setData: (update: (previous: T) => T) => setData(update),
                errors: server.errors,
                clearErrors: () => undefined,
                processing: server.processing,
                isDirty: JSON.stringify(data) !== JSON.stringify(initial),
                post: formPost,
                put: formPut,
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

import ZonesCreate from '@/pages/Zones/Create';
import ZonesEdit from '@/pages/Zones/Edit';
import ZonesIndex from '@/pages/Zones/Index';
import ZonesShow from '@/pages/Zones/Show';
import { ZONES } from './definitions';
import { catalogForm, catalogSchema } from './schemas/catalog';

const zone: Modules.Zones.Data.ZoneData = {
    uuid: '0192f0c0-0000-7000-8000-000000000002',
    zone_name: 'Attic',
    zone_type: 'roof',
    code: 'ATT-1',
    description: null,
    created_by: null,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const deleted = { ...zone, deleted_at: '2026-12-02T10:00:00+00:00' };

const index = (rows: Modules.Zones.Data.ZoneData[] = [zone]) => (
    <ZonesIndex
        zones={{ data: rows, current_page: 1, per_page: 15, total: rows.length }}
        filters={{
            zoneType: null,
            search: null,
            trashed: false,
            sort: 'zone_name',
            page: 1,
            perPage: 15,
        }}
        canCreate
        canView
        canUpdate
        canDelete
        canRestore
        canBulkDelete
        canBulkRestore
    />
);

const show = (record: Modules.Zones.Data.ZoneData) => (
    <ZonesShow
        zone={{ data: record }}
        canUpdate={record.deleted_at === null}
        canDelete={record.deleted_at === null}
        canRestore={record.deleted_at !== null}
    />
);

/** The forms probe name availability, which needs a query client. */
const renderForm = (form: ReactNode) =>
    render(<QueryClientProvider client={new QueryClient()}>{form}</QueryClientProvider>);

const openRowAction = async (name: string): Promise<void> => {
    fireEvent.click(screen.getByRole('button', { name: 'Actions for Attic' }));
    fireEvent.click(await screen.findByRole('menuitem', { name }));
};

const confirmDelete = async (): Promise<void> => {
    const dialog = await screen.findByRole('dialog');
    const confirm = Array.from(dialog.querySelectorAll('button')).find(
        (button) => button.textContent === 'Delete',
    );
    fireEvent.click(confirm as HTMLButtonElement);
};

const submitForm = (): void => {
    fireEvent.submit(document.querySelector('form') as HTMLFormElement);
};

const focusedRole = (): string | null | undefined => document.activeElement?.getAttribute('role');

afterEach(() => {
    cleanup();
});

beforeEach(() => {
    vi.clearAllMocks();
    formStore.set({ processing: false, errors: {} });
    page.url = '/zones';
    page.props.errors = {};
});

describe('zone schema', () => {
    const valid: Record<string, string> = { ...catalogForm(ZONES), zone_name: 'Attic' };
    const accepts = (patch: Record<string, string>): boolean =>
        catalogSchema(ZONES).safeParse({ ...valid, ...patch }).success;

    it('starts on the server default type and accepts only known ones', () => {
        expect(valid.zone_type).toBe('interior');
        expect(accepts({ zone_type: 'roof' })).toBe(true);
        expect(accepts({ zone_type: 'basement' })).toBe(false);
    });

    it('mirrors the code rule: optional, 20 ASCII letters, digits, - and _', () => {
        expect([accepts({ code: '' }), accepts({ code: 'att_1-B' })]).toEqual([true, true]);
        expect(
            ['AT 1', 'ÁTICO', 'A.1', 'X'.repeat(21)].filter((code) => accepts({ code })),
        ).toEqual([]);
    });
});

describe('ZonesIndex', () => {
    it('has no structural accessibility violations and labels the type', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('Roof');
        expect(container.textContent).toContain('1 record matches the current view.');
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('reads the type filter from the URL under the key the server expects', () => {
        page.url = '/zones?filter%5Bzone_type%5D=roof';
        render(index());

        expect(screen.getByRole('button', { name: 'Remove filter Type: Roof' })).toBeTruthy();
    });

    it('shows a refused type filter instead of passing off stale rows', () => {
        page.props.errors = { zone_type: 'The selected zone type is invalid.' };
        render(index());

        expect(screen.getByRole('alert').textContent).toContain('zone type is invalid');
    });

    it('moves focus to the result summary after a delete', async () => {
        const view = render(index());
        await openRowAction('Delete');
        expect(destroy).not.toHaveBeenCalled();
        await confirmDelete();

        act(() => {
            view.rerender(index([]));
            destroy.mock.calls[0]?.[1].onSuccess?.();
            destroy.mock.calls[0]?.[1].onFinish?.();
        });

        await waitFor(() => expect(focusedRole()).toBe('status'));
    });

    it('does not repeat a write in flight, and says so when it is interrupted', async () => {
        render(index([deleted]));
        await openRowAction('Restore');
        await openRowAction('Restore');
        expect(patch).toHaveBeenCalledTimes(1);

        act(() => {
            patch.mock.calls[0]?.[2].onCancel?.();
            patch.mock.calls[0]?.[2].onFinish?.();
        });

        expect(screen.getByText(INTERRUPTED_COPY)).toBeTruthy();
    });
});

describe('ZonesShow', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(show(zone));

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('keeps focus on the record once Delete is replaced by Restore', async () => {
        const view = render(show(zone));
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        await confirmDelete();

        act(() => {
            view.rerender(show(deleted));
            destroy.mock.calls[0]?.[1].onSuccess?.();
            destroy.mock.calls[0]?.[1].onFinish?.();
        });

        await waitFor(() => expect(document.activeElement?.tagName).toBe('SECTION'));
        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
    });
});

describe('zone form pages', () => {
    it('Create has no structural accessibility violations', async () => {
        const { container } = renderForm(<ZonesCreate />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('Edit has no structural accessibility violations', async () => {
        const { container } = renderForm(<ZonesEdit zone={{ data: zone }} />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('focuses the summary when the server rejects the code', () => {
        renderForm(<ZonesCreate />);

        act(() => formStore.set({ processing: true }));
        act(() =>
            formStore.set({ processing: false, errors: { code: 'This code is already in use.' } }),
        );

        expect(focusedRole()).toBe('alert');
        expect(document.activeElement?.textContent).toContain('Code');
        expect(screen.getAllByText('This code is already in use.')).toHaveLength(1);
    });

    it('keeps the draft, explains a server failure and focuses it', () => {
        renderForm(<ZonesEdit zone={{ data: zone }} />);
        submitForm();
        expect(formPut.mock.calls[0]?.[0]).toBe(`/zones/${zone.uuid}`);

        act(() => formStore.set({ processing: true }));
        act(() => {
            formPut.mock.calls[0]?.[1].onHttpException?.({ status: 500 });
            formStore.set({ processing: false });
        });

        expect(focusedRole()).toBe('alert');
        expect(document.activeElement?.textContent).toContain('could not complete the action');
        expect(
            (screen.getByRole('textbox', { name: /^Zone name/ }) as HTMLInputElement).value,
        ).toBe('Attic');
    });

    it('does not post twice while the first save is in flight', () => {
        renderForm(<ZonesEdit zone={{ data: zone }} />);
        act(() => formStore.set({ processing: true }));
        submitForm();

        expect(formPut).not.toHaveBeenCalled();
        expect(formPost).not.toHaveBeenCalled();
    });
});
