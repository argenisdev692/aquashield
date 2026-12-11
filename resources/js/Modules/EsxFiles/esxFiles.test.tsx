// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

type VisitOptions = {
    forceFormData?: boolean;
    onSuccess?: () => void;
    onFinish?: () => void;
};

type Transform = (data: Record<string, unknown>) => Record<string, unknown>;

const { destroy, patch, formPost, formPut, formTransform, formStore, page } = vi.hoisted(() => {
    // The server's side of a form. A subscribable store, so a change re-renders
    // the way Inertia's own state does.
    let state = { processing: false, errors: {} as Record<string, string> };
    const listeners = new Set<() => void>();

    return {
        destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
        patch: vi.fn<(url: string, data: unknown, options: VisitOptions) => void>(),
        formPost: vi.fn<(url: string, options: VisitOptions) => void>(),
        formPut: vi.fn<(url: string, options: VisitOptions) => void>(),
        formTransform: vi.fn<(callback: Transform) => void>(),
        formStore: {
            get: () => state,
            set: (change: Partial<typeof state>) => {
                state = { ...state, ...change };
                listeners.forEach((listener) => listener());
            },
            subscribe: (listener: () => void) => {
                listeners.add(listener);

                return () => void listeners.delete(listener);
            },
        },
        page: { url: '/esx-files', props: { errors: {} as Record<string, string> } },
    };
});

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
            post: vi.fn<() => void>(),
            visit: vi.fn<() => void>(),
            reload: vi.fn<() => void>(),
            on: () => () => undefined,
        },
        useForm: <T extends Record<string, unknown>>(initial: T) => {
            const [data, setData] = useState(initial);
            const server = useSyncExternalStore(formStore.subscribe, formStore.get);

            return {
                data,
                setData: (update: (previous: T) => T) => setData(update),
                errors: server.errors,
                clearErrors: () => undefined,
                setDefaults: () => undefined,
                processing: server.processing,
                progress: null,
                isDirty: data !== initial,
                transform: formTransform,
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

import EsxFilesCreate from '@/pages/EsxFiles/Create';
import EsxFilesEdit from '@/pages/EsxFiles/Edit';
import EsxFilesIndex from '@/pages/EsxFiles/Index';
import EsxFilesShow from '@/pages/EsxFiles/Show';
import { esxFileDownloadUrl, esxFileUrl } from './definitions';
import { assignmentsForm, assignmentsSchema } from './schemas/assignments';
import { ESX_MAX_FILE_MB, esxFileForm, esxFileSchema } from './schemas/esxFile';

const UUID = '0192f0c0-0000-7000-8000-000000000001';
const ADA = { value: '0192f0c0-0000-7000-8000-0000000000a1', label: 'Ada Lovelace' };
const GRACE = { value: '0192f0c0-0000-7000-8000-0000000000a2', label: 'Grace Hopper' };

const file: Modules.EsxFiles.Data.EsxFileData = {
    uuid: UUID,
    file_name: 'Smith roof estimate',
    file_size: 2_621_440,
    uploader: ADA,
    assignees: [GRACE],
    can_manage: true,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const deletedFile = { ...file, deleted_at: '2026-12-02T10:00:00+00:00' };
// Somebody else's file, shared with the viewer: nothing to change, nobody else to see.
const sharedFile = { ...file, can_manage: false, assignees: null };

const filters: Modules.EsxFiles.Data.EsxFileFilterData = {
    uploaded_by: null,
    public_adjuster: null,
    date_from: null,
    date_to: null,
    search: null,
    trashed: false,
    sort: '-created_at',
    page: 1,
    perPage: 15,
};

const can = {
    canCreate: true,
    canView: true,
    canUpdate: true,
    canDelete: true,
    canRestore: true,
    canBulkDelete: true,
    canBulkRestore: true,
    canExport: true,
};

const list = (rows: Modules.EsxFiles.Data.EsxFileData[]) => ({
    data: rows,
    current_page: 1,
    per_page: 15,
    total: rows.length,
});

const detail = (data: Modules.EsxFiles.Data.EsxFileData) => ({ data });

const esx = (name = 'estimate.esx', bytes = 8): File =>
    new File([new Uint8Array(bytes)], name, { type: 'application/octet-stream' });

const chooseFile = (chosen: File): void => {
    const input = document.querySelector('input[type="file"]') as HTMLInputElement;

    fireEvent.change(input, { target: { files: [chosen] } });
};

const submitForm = (container: HTMLElement): void => {
    fireEvent.submit(container.querySelector('form') as HTMLFormElement);
};

afterEach(() => {
    cleanup();
});

beforeEach(() => {
    vi.clearAllMocks();
    formStore.set({ processing: false, errors: {} });
    page.props.errors = {};
});

describe('ESX file schema', () => {
    it('needs a file to upload, but not to rename', () => {
        const values = esxFileForm(file);

        expect(esxFileSchema(true).safeParse(values).success).toBe(false);
        expect(esxFileSchema(true).safeParse({ ...values, file: esx() }).success).toBe(true);
        expect(esxFileSchema(false).safeParse(values).success).toBe(true);
    });

    it('accepts an .esx up to the size limit, and nothing else', () => {
        const schema = esxFileSchema(true);
        const accepts = (chosen: File) =>
            schema.safeParse({ ...esxFileForm(), file: chosen }).success;

        expect(accepts(esx('a.esx'))).toBe(true);
        expect(accepts(esx('A.ESX'))).toBe(true);
        expect(accepts(esx('a.zip'))).toBe(false);
        expect(accepts(esx('a.esx.exe'))).toBe(false);
        expect(accepts(esx('noextension'))).toBe(false);
        expect(accepts(esx('big.esx', ESX_MAX_FILE_MB * 1024 * 1024 + 1))).toBe(false);
    });

    it('allows a blank name and refuses a path separator or control character', () => {
        const schema = esxFileSchema(false);
        const accepts = (name: string) =>
            schema.safeParse({ ...esxFileForm(file), file_name: name }).success;

        expect(accepts('')).toBe(true);
        expect(accepts('Smith roof (v2)')).toBe(true);
        expect(accepts('../etc/passwd')).toBe(false);
        expect(accepts('a\\b')).toBe(false);
        expect(accepts('a\u0000b')).toBe(false);
        expect(accepts('a'.repeat(201))).toBe(false);
    });

    it('starts a form from the file and leaves the upload empty', () => {
        expect(esxFileForm(file)).toEqual({ file_name: 'Smith roof estimate', file: null });
        expect(esxFileForm()).toEqual({ file_name: '', file: null });
    });
});

describe('assignments schema', () => {
    it('accepts none (unshare), one, and refuses duplicates, strangers and too many', () => {
        const accepts = (uuids: string[]) =>
            assignmentsSchema.safeParse({ public_adjuster_uuids: uuids }).success;

        expect(accepts([])).toBe(true);
        expect(accepts([ADA.value])).toBe(true);
        expect(accepts([ADA.value, ADA.value])).toBe(false);
        expect(accepts(['not-a-uuid'])).toBe(false);
        expect(
            accepts(
                Array.from(
                    { length: 51 },
                    (_, i) => `0192f0c0-0000-7000-8000-${String(i).padStart(12, '0')}`,
                ),
            ),
        ).toBe(false);
    });

    it('starts from who has the file, and from nobody when the server hides it', () => {
        expect(assignmentsForm(file).public_adjuster_uuids).toEqual([GRACE.value]);
        expect(assignmentsForm(sharedFile).public_adjuster_uuids).toEqual([]);
    });
});

describe('EsxFilesIndex', () => {
    const index = (rows = [file], extra: Partial<Record<string, unknown>> = {}) => (
        <EsxFilesIndex files={list(rows)} filters={filters} {...can} {...extra} />
    );

    it('has no structural accessibility violations and announces the result count', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('1 file matches the current view.');
        expect(screen.getByRole('link', { name: 'Smith roof estimate' }).getAttribute('href')).toBe(
            esxFileUrl(UUID),
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('says what a viewer may not know instead of "not shared"', () => {
        render(index([sharedFile]));

        expect(screen.getByText('Shared with you')).toBeTruthy();
        expect(screen.queryByText('Not shared')).toBeNull();
    });

    it('offers every action on an owned live row', async () => {
        render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Smith roof estimate' }));

        for (const name of ['View', 'Download', 'Edit', 'Delete']) {
            expect(await screen.findByRole('menuitem', { name })).toBeTruthy();
        }
        expect(screen.queryByRole('menuitem', { name: 'Restore' })).toBeNull();
    });

    it('offers a file shared by someone else no change, whatever the permissions', async () => {
        render(index([sharedFile]));
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Smith roof estimate' }));

        expect(await screen.findByRole('menuitem', { name: 'Download' })).toBeTruthy();
        expect(screen.queryByRole('menuitem', { name: 'Edit' })).toBeNull();
        expect(screen.queryByRole('menuitem', { name: 'Delete' })).toBeNull();
    });

    it('offers a deleted row only a restore, with no download', async () => {
        render(index([deletedFile]));
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Smith roof estimate' }));

        expect(await screen.findByRole('menuitem', { name: 'Restore' })).toBeTruthy();
        expect(screen.queryByRole('menuitem', { name: 'Download' })).toBeNull();
        expect(screen.queryByRole('menuitem', { name: 'Edit' })).toBeNull();
    });

    it('deletes only after confirming', async () => {
        render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Smith roof estimate' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Delete',
        );
        fireEvent.click(confirm as HTMLButtonElement);

        expect(destroy.mock.calls[0]?.[0]).toBe(esxFileUrl(UUID));
    });

    it('shows a refused filter instead of passing off stale rows', () => {
        page.props.errors = { public_adjuster: 'The selected public adjuster is invalid.' };
        render(index([file], { publicAdjusters: [ADA, GRACE] }));

        expect(screen.getByRole('alert').textContent).toContain('public adjuster is invalid');
    });

    it('hides the export menu without the export permission', () => {
        render(index([file], { canExport: false }));

        expect(screen.queryByRole('button', { name: /export/i })).toBeNull();
    });

    it('offers no upload to someone who may not create', () => {
        render(index([file], { canCreate: false }));

        expect(screen.queryByRole('link', { name: /Upload ESX file/ })).toBeNull();
    });
});

describe('EsxFilesShow', () => {
    const show = (data = file, extra: Partial<Record<string, unknown>> = {}) => (
        <EsxFilesShow
            file={detail(data)}
            canUpdate
            canDelete
            canRestore={false}
            canAssign={false}
            {...extra}
        />
    );

    it('has no structural accessibility violations, live or deleted', async () => {
        const live = render(show());

        expect(screen.getByRole('button', { name: /Download/ }).getAttribute('href')).toBe(
            esxFileDownloadUrl(file),
        );
        expect(screen.getByText('2.5 MB')).toBeTruthy();
        expect(await a11yViolations(live.container)).toEqual([]);
        live.unmount();

        const trashed = render(
            show(deletedFile, { canUpdate: false, canDelete: false, canRestore: true }),
        );

        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Download/ })).toBeNull();
        expect(await a11yViolations(trashed.container)).toEqual([]);
    });

    it('lists who has the file, read-only, for someone who cannot assign', () => {
        render(show());

        expect(screen.getByText('Grace Hopper')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Save sharing' })).toBeNull();
    });

    it('tells a recipient it was shared with them rather than listing anyone', () => {
        render(show(sharedFile, { canUpdate: false, canDelete: false }));

        expect(screen.getByText(/Its owner shared this file with you/)).toBeTruthy();
        expect(screen.queryByText('Grace Hopper')).toBeNull();
    });

    it('offers the sharing form to someone who may assign, and saves the full set', async () => {
        const { container } = render(
            show(file, { canAssign: true, publicAdjusters: [ADA, GRACE] }),
        );

        expect(screen.getByRole('button', { name: 'Save sharing' })).toBeTruthy();
        expect(await a11yViolations(container)).toEqual([]);

        const form = screen.getByRole('button', { name: 'Save sharing' }).closest('form');
        fireEvent.submit(form as HTMLFormElement);

        expect(formPut).toHaveBeenCalledTimes(1);
        expect(formPut.mock.calls[0]?.[0]).toBe(esxFileUrl(UUID, '/assignments'));
    });
});

describe('EsxFileForm', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(<EsxFilesCreate />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('does not send an upload without a file', async () => {
        const { container } = render(<EsxFilesCreate />);

        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Choose a file to upload')).length).toBeGreaterThan(0);
    });

    it('sends an upload as multipart and lets the server name it when the name is blank', () => {
        const { container } = render(<EsxFilesCreate />);
        const chosen = esx('Smith roof.esx');

        chooseFile(chosen);
        submitForm(container);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe('/esx-files');
        expect(formPost.mock.calls[0]?.[1].forceFormData).toBe(true);

        const transform = formTransform.mock.calls[0]?.[0];
        expect(transform?.({ file_name: '', file: chosen })).toEqual({ file: chosen });
        expect(transform?.({ file_name: 'Smith roof', file: chosen })).toEqual({
            file_name: 'Smith roof',
            file: chosen,
        });
    });

    it('renames through a spoofed PUT and keeps the stored file when none is chosen', () => {
        const { container } = render(<EsxFilesEdit file={detail(file)} />);

        submitForm(container);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe(esxFileUrl(UUID));

        const payload = formTransform.mock.calls[0]?.[0]({
            file_name: 'Smith roof estimate',
            file: null,
        });
        expect(payload).toEqual({ _method: 'put', file_name: 'Smith roof estimate' });
    });

    it('does not send a name with a path separator', async () => {
        const { container } = render(<EsxFilesEdit file={detail(file)} />);

        fireEvent.change(screen.getByRole('textbox', { name: /^Name/ }), {
            target: { value: '../secret' },
        });
        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText(/cannot contain slashes/)).length).toBeGreaterThan(0);
    });
});
