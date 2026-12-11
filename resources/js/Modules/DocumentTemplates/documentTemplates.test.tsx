// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

type VisitOptions = {
    forceFormData?: boolean;
    onSuccess?: () => void;
    onFinish?: () => void;
    onHttpException?: (response: { status: number }) => void;
};

type Transform = (data: Record<string, unknown>) => Record<string, unknown>;

const { destroy, patch, formPost, formTransform, formStore, page } = vi.hoisted(() => {
    // The server's side of a form. A subscribable store, so a change re-renders
    // the way Inertia's own state does.
    let state = { processing: false, errors: {} as Record<string, string> };
    const listeners = new Set<() => void>();

    return {
        destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
        patch: vi.fn<(url: string, data: unknown, options: VisitOptions) => void>(),
        formPost: vi.fn<(url: string, options: VisitOptions) => void>(),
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
        page: { url: '/document-templates', props: { errors: {} as Record<string, string> } },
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
                processing: server.processing,
                isDirty: data !== initial,
                transform: formTransform,
                post: formPost,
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

import AdjusterTemplatesIndex from '@/pages/DocumentTemplateAdjusters/Index';
import AllianceTemplatesEdit from '@/pages/DocumentTemplateAlliances/Edit';
import AllianceTemplatesIndex from '@/pages/DocumentTemplateAlliances/Index';
import TemplatesCreate from '@/pages/DocumentTemplates/Create';
import TemplatesIndex from '@/pages/DocumentTemplates/Index';
import TemplatesShow from '@/pages/DocumentTemplates/Show';
import {
    DOCUMENT_TEMPLATE_ALLIANCES,
    DOCUMENT_TEMPLATES,
    templateDownloadUrl,
    templatePdfUrl,
    templateUrl,
} from './definitions';
import { TEMPLATE_MAX_FILE_MB, templateForm, templateSchema } from './schemas/template';

const UUID = '0192f0c0-0000-7000-8000-000000000001';
const COMPANY = { value: '0192f0c0-0000-7000-8000-0000000000a1', label: 'Acme Restoration' };

const template: Modules.DocumentTemplates.Data.DocumentTemplateData = {
    uuid: UUID,
    template_name: 'Company agreement',
    template_description: 'Signed at the start of every claim.',
    template_type: 'Agreement',
    file_name: 'agreement.pdf',
    file_extension: 'pdf',
    uploaded_by_name: 'Ada Lovelace',
    alliance_company: null,
    public_adjuster: null,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};

const htmlTemplate = { ...template, file_name: 'w9.html', file_extension: 'html' };
const deletedTemplate = { ...template, deleted_at: '2026-12-02T10:00:00+00:00' };
const allianceTemplate = { ...template, alliance_company: COMPANY };

const filters: Modules.DocumentTemplates.Data.DocumentTemplateFilterData = {
    type: null,
    uploaded_by: null,
    alliance_company: null,
    date_from: null,
    date_to: null,
    public_adjuster: null,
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

const list = (rows: Modules.DocumentTemplates.Data.DocumentTemplateData[]) => ({
    data: rows,
    current_page: 1,
    per_page: 15,
    total: rows.length,
});

const detail = (data: Modules.DocumentTemplates.Data.DocumentTemplateData) => ({ data });

const pdfFile = (name = 'agreement.pdf', bytes = 8): File =>
    new File([new Uint8Array(bytes)], name, { type: 'application/pdf' });

const chooseFile = (file: File): void => {
    const input = document.querySelector('input[type="file"]') as HTMLInputElement;

    fireEvent.change(input, { target: { files: [file] } });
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

describe('template schema', () => {
    const owned = DOCUMENT_TEMPLATE_ALLIANCES;

    it('needs a file to create, but not to edit', () => {
        const values = templateForm(DOCUMENT_TEMPLATES, template);

        expect(templateSchema(DOCUMENT_TEMPLATES, true).safeParse(values).success).toBe(false);
        expect(
            templateSchema(DOCUMENT_TEMPLATES, true).safeParse({ ...values, file: pdfFile() })
                .success,
        ).toBe(true);
        expect(templateSchema(DOCUMENT_TEMPLATES, false).safeParse(values).success).toBe(true);
    });

    it('accepts PDF, DOCX and HTML up to the size limit, and nothing else', () => {
        const values = templateForm(DOCUMENT_TEMPLATES, template);
        const schema = templateSchema(DOCUMENT_TEMPLATES, true);
        const accepts = (file: File) => schema.safeParse({ ...values, file }).success;

        expect(accepts(pdfFile('a.pdf'))).toBe(true);
        expect(accepts(pdfFile('a.DOCX'))).toBe(true);
        expect(accepts(pdfFile('a.html'))).toBe(true);
        expect(accepts(pdfFile('a.exe'))).toBe(false);
        expect(accepts(pdfFile('noextension'))).toBe(false);
        expect(accepts(pdfFile('big.pdf', TEMPLATE_MAX_FILE_MB * 1024 * 1024 + 1))).toBe(false);
    });

    it('requires the owner only where the kind has one', () => {
        const values = { ...templateForm(owned, allianceTemplate), alliance_company_uuid: '' };

        expect(templateSchema(owned, false).safeParse(values).success).toBe(false);
        expect(
            templateSchema(owned, false).safeParse({
                ...values,
                alliance_company_uuid: COMPANY.value,
            }).success,
        ).toBe(true);
        expect(
            templateSchema(DOCUMENT_TEMPLATES, false).safeParse({
                ...values,
                template_name: 'A',
                template_type: 'B',
            }).success,
        ).toBe(true);
    });

    it('starts a form from the template and keeps the other kind’s owner empty', () => {
        const values = templateForm(owned, allianceTemplate);

        expect(values.template_name).toBe('Company agreement');
        expect(values.alliance_company_uuid).toBe(COMPANY.value);
        expect(values.public_adjuster_uuid).toBe('');
        expect(values.file).toBeNull();
    });
});

describe('TemplatesIndex', () => {
    const index = (rows = [template]) => (
        <TemplatesIndex templates={list(rows)} filters={filters} types={['Agreement']} {...can} />
    );

    it('has no structural accessibility violations and announces the result count', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('1 template matches the current view.');
        expect(screen.getByRole('link', { name: 'Company agreement' }).getAttribute('href')).toBe(
            `/document-templates/${UUID}`,
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('offers the file actions only for a live row, and a PDF print only for HTML', async () => {
        const { unmount } = render(index([template]));
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Company agreement' }));
        await screen.findByRole('menuitem', { name: 'Download' });
        expect(screen.queryByRole('menuitem', { name: 'Open as PDF' })).toBeNull();
        unmount();

        const html = render(index([htmlTemplate]));
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Company agreement' }));
        expect(await screen.findByRole('menuitem', { name: 'Open as PDF' })).toBeTruthy();
        html.unmount();

        render(index([deletedTemplate]));
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Company agreement' }));
        expect(await screen.findByRole('menuitem', { name: 'Restore' })).toBeTruthy();
        expect(screen.queryByRole('menuitem', { name: 'Download' })).toBeNull();
        expect(screen.queryByRole('menuitem', { name: 'Edit' })).toBeNull();
    });

    it('deletes only after confirming', async () => {
        render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Company agreement' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Delete',
        );
        fireEvent.click(confirm as HTMLButtonElement);

        expect(destroy.mock.calls[0]?.[0]).toBe(`/document-templates/${UUID}`);
    });

    it('shows a refused filter instead of passing off stale rows', () => {
        page.props.errors = { type: 'The type field must not be greater than 100 characters.' };
        render(index());

        expect(screen.getByRole('alert').textContent).toContain('100 characters');
    });

    it('hides the export menu without the export permission', () => {
        render(
            <TemplatesIndex
                templates={list([template])}
                filters={filters}
                types={[]}
                {...can}
                canExport={false}
            />,
        );

        expect(screen.queryByRole('button', { name: /export/i })).toBeNull();
    });
});

describe('owned template indexes', () => {
    it('shows the alliance company of each row', () => {
        render(
            <AllianceTemplatesIndex
                templates={list([allianceTemplate])}
                filters={filters}
                types={[]}
                allianceCompanies={[COMPANY]}
                {...can}
            />,
        );

        expect(screen.getByRole('columnheader', { name: /Alliance company/ })).toBeTruthy();
        expect(screen.getByText('Acme Restoration')).toBeTruthy();
    });

    it('renders for an adjuster who is given no list of the others', async () => {
        const { container } = render(
            <AdjusterTemplatesIndex
                templates={list([template])}
                filters={filters}
                types={[]}
                {...can}
                canCreate={false}
                canUpdate={false}
            />,
        );

        expect(screen.getByRole('columnheader', { name: /Public adjuster/ })).toBeTruthy();
        expect(await a11yViolations(container)).toEqual([]);
    });
});

describe('TemplatesShow', () => {
    it('has no structural accessibility violations, live or deleted', async () => {
        const live = render(
            <TemplatesShow
                template={detail(htmlTemplate)}
                canUpdate
                canDelete
                canRestore={false}
            />,
        );

        expect(screen.getByRole('button', { name: /Download/ }).getAttribute('href')).toBe(
            templateDownloadUrl(DOCUMENT_TEMPLATES, htmlTemplate),
        );
        const pdf = screen.getByRole('button', { name: /Open as PDF/ });
        expect(pdf.getAttribute('href')).toBe(templatePdfUrl(DOCUMENT_TEMPLATES, htmlTemplate));
        expect(pdf.getAttribute('rel')).toContain('noopener');
        expect(await a11yViolations(live.container)).toEqual([]);
        live.unmount();

        const trashed = render(
            <TemplatesShow
                template={detail(deletedTemplate)}
                canUpdate={false}
                canDelete={false}
                canRestore
            />,
        );

        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Download/ })).toBeNull();
        expect(await a11yViolations(trashed.container)).toEqual([]);
    });

    it('offers no PDF print for a PDF file', () => {
        render(
            <TemplatesShow template={detail(template)} canUpdate canDelete canRestore={false} />,
        );

        expect(screen.queryByRole('button', { name: /Open as PDF/ })).toBeNull();
    });
});

describe('TemplateForm', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(<TemplatesCreate />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('does not send a new template without a file', async () => {
        const { container } = render(<TemplatesCreate />);

        fireEvent.change(screen.getByRole('textbox', { name: /^Name/ }), {
            target: { value: 'W-9' },
        });
        fireEvent.change(screen.getByRole('textbox', { name: /^Type/ }), {
            target: { value: 'Tax form' },
        });
        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Choose a file to upload')).length).toBeGreaterThan(0);
    });

    it('sends a new template as multipart, with its file and no method override', () => {
        const { container } = render(<TemplatesCreate />);
        const file = pdfFile('w9.pdf');

        fireEvent.change(screen.getByRole('textbox', { name: /^Name/ }), {
            target: { value: 'W-9' },
        });
        fireEvent.change(screen.getByRole('textbox', { name: /^Type/ }), {
            target: { value: 'Tax form' },
        });
        chooseFile(file);
        submitForm(container);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe('/document-templates');
        expect(formPost.mock.calls[0]?.[1].forceFormData).toBe(true);

        const payload = formTransform.mock.calls[0]?.[0]({
            template_name: 'W-9',
            template_type: 'Tax form',
            template_description: '',
            alliance_company_uuid: '',
            public_adjuster_uuid: '',
            file,
        });
        expect(payload).toEqual({
            template_name: 'W-9',
            template_type: 'Tax form',
            template_description: '',
            file,
        });
    });

    it('updates through a spoofed PUT and keeps the stored file when none is chosen', () => {
        const { container } = render(
            <AllianceTemplatesEdit
                template={detail(allianceTemplate)}
                allianceCompanies={[COMPANY]}
            />,
        );

        submitForm(container);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe(templateUrl(DOCUMENT_TEMPLATE_ALLIANCES, UUID));

        const payload = formTransform.mock.calls[0]?.[0]({
            template_name: 'Company agreement',
            template_type: 'Agreement',
            template_description: 'Signed at the start of every claim.',
            alliance_company_uuid: COMPANY.value,
            public_adjuster_uuid: '',
            file: null,
        });
        expect(payload).toEqual({
            _method: 'put',
            template_name: 'Company agreement',
            template_type: 'Agreement',
            template_description: 'Signed at the start of every claim.',
            alliance_company_uuid: COMPANY.value,
        });
    });

    it('keeps a deleted owner choosable on edit', () => {
        render(
            <AllianceTemplatesEdit template={detail(allianceTemplate)} allianceCompanies={[]} />,
        );

        expect(screen.getByRole('combobox', { name: /Alliance company/ }).textContent).toContain(
            'Acme Restoration',
        );
    });
});
