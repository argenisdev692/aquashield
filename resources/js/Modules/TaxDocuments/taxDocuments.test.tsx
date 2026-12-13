// @vitest-environment jsdom
import type { ReactNode } from 'react';
import {
    act,
    cleanup,
    fireEvent,
    render,
    renderHook,
    screen,
    waitFor,
    within,
} from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';

type VisitOptions = {
    forceFormData?: boolean;
    preserveState?: boolean | 'errors';
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
};

type Transform = (data: Record<string, unknown>) => Record<string, unknown>;

const {
    destroy,
    formPost,
    formPut,
    formTransform,
    formStore,
    page,
    downloadFile,
    saveFile,
    pads,
    routerOn,
} = vi.hoisted(() => {
    // The server's side of a form: a store a change re-renders from, like Inertia's own state.
    let state = { processing: false, errors: {} as Record<string, string> };
    const listeners = new Set<() => void>();

    return {
        destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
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
        page: { url: '/tax-documents', props: { errors: {} as Record<string, string> } },
        downloadFile: vi.fn<(path: string, signal?: AbortSignal) => Promise<unknown>>(),
        saveFile: vi.fn<(blob: Blob, filename: string | null, fallback: string) => void>(),
        // Every pad the page created, so a test can lift the pen.
        pads: [] as Array<{ stroke: () => void }>,
        routerOn: vi.fn<(type: string, listener: (event: unknown) => void) => () => void>(
            () => () => undefined,
        ),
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
            patch: vi.fn<() => void>(),
            post: vi.fn<() => void>(),
            visit: vi.fn<() => void>(),
            reload: vi.fn<() => void>(),
            on: routerOn,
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
                put: formPut,
            };
        },
    };
});

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({
        title,
        actions,
        children,
    }: {
        title: string;
        actions?: ReactNode;
        children: ReactNode;
    }) => (
        <main>
            <h1>{title}</h1>
            {actions}
            {children}
        </main>
    ),
}));

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    downloadFile,
}));

vi.mock('@/lib/download', () => ({ saveDownloadedFile: saveFile }));

// jsdom has no canvas; the pad is the library's, so only its contract is stood in for.
vi.mock('signature_pad', () => ({
    default: class {
        private readonly listeners = new Set<() => void>();

        constructor() {
            pads.push({ stroke: () => this.listeners.forEach((listener) => listener()) });
        }

        addEventListener(_type: string, listener: () => void): void {
            this.listeners.add(listener);
        }

        removeEventListener(_type: string, listener: () => void): void {
            this.listeners.delete(listener);
        }

        isEmpty = (): boolean => false;
        toDataURL = (): string => 'data:image/png;base64,AAAA';
        toData = (): unknown[] => [];
        fromData = (): void => undefined;
        fromDataURL = (): Promise<void> => Promise.resolve();
        clear = (): void => undefined;
        on = (): void => undefined;
        off = (): void => undefined;
    },
}));

import CreateDraft from '@/pages/TaxDocuments/Create';
import EditDraft from '@/pages/TaxDocuments/Edit';
import PayeesIndex from '@/pages/TaxDocuments/Index';
import PayeeShow from '@/pages/TaxDocuments/Show';
import SignDraft from '@/pages/TaxDocuments/Sign';
import { HttpRequestError } from '@/lib/http';
import {
    draftsUrl,
    formatTin,
    formUrl,
    newDraftUrl,
    payeeUrl,
    signingGaps,
    type Payee,
    type W9Abilities,
    type W9Form,
} from './definitions';
import { useW9Download } from './hooks/useW9Download';
import { newPayee, payeeSchema, renameSchema } from './schemas/payee';
import {
    newSignedCopy,
    newSigning,
    signedCopySchema,
    signedCopySchemaFor,
    signingSchema,
} from './schemas/signing';
import { w9Form, w9Payload, w9Schema } from './schemas/w9';

const PAYEE = '0192f0c0-0000-7000-8000-000000000001';
const DRAFT = '0192f0c0-0000-7000-8000-000000000002';
const SIGNED = '0192f0c0-0000-7000-8000-000000000003';

const w9 = (overrides: Partial<W9Form> = {}): W9Form => ({
    uuid: DRAFT,
    version: 2,
    status: 'draft',
    form_revision: '2024-03',
    name: 'Example Company LLC',
    business_name: null,
    tax_classification: 'partnership',
    llc_classification: null,
    other_classification: null,
    has_foreign_partners: false,
    exempt_payee_code: null,
    fatca_code: null,
    address: '100 Sample Street',
    address_2: null,
    city: 'Houston',
    state: 'TX',
    zip_code: '77000',
    requester_name_address: null,
    account_numbers: null,
    tin_type: 'ein',
    masked_tin: '**-***4321',
    backup_withholding: false,
    signed_by_name: null,
    signed_at: null,
    signed_on: null,
    has_signed_copy: false,
    created_at: '2026-12-01T10:00:00+00:00',
    ...overrides,
});

const signed = w9({
    uuid: SIGNED,
    version: 1,
    status: 'signed',
    signed_by_name: 'Ada Lovelace',
    signed_at: '2026-11-20T15:00:00+00:00',
    signed_on: '2026-11-20',
    has_signed_copy: true,
});

const payee = (overrides: Partial<Payee> = {}): Payee => ({
    uuid: PAYEE,
    kind: 'vendor',
    display_name: 'Sample Vendor',
    current_form: null,
    forms: [],
    ...overrides,
});

const rights = (uuid: string, overrides: Partial<W9Abilities> = {}): W9Abilities => ({
    uuid,
    edit: false,
    delete: false,
    sign: false,
    file_signed_copy: false,
    download: false,
    ...overrides,
});

const draftRights = rights(DRAFT, {
    edit: true,
    delete: true,
    sign: true,
    file_signed_copy: true,
    download: true,
});

const certification = {
    revision: '2024-03',
    wording: [
        'Under penalties of perjury, I certify that:',
        '1. The number shown on this form is my correct taxpayer identification number; and',
        '2. I am not subject to backup withholding because I am exempt; and',
    ].join('\n'),
    sha256: 'a'.repeat(64),
    item2_struck: false,
    draft_sha256: 'b'.repeat(64),
};

const list = (rows: Payee[]) => ({ data: rows, current_page: 1, per_page: 15, total: rows.length });

const filters = { search: null, kind: null, page: 1, per_page: 15 };

const submitForm = (container: HTMLElement): void => {
    fireEvent.submit(container.querySelector('form') as HTMLFormElement);
};

afterEach(() => {
    cleanup();
});

beforeEach(() => {
    vi.clearAllMocks();
    pads.length = 0;
    formStore.set({ processing: false, errors: {} });
    page.props.errors = {};
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
});

describe('definitions', () => {
    it('builds every URL from the same prefix the routes use', () => {
        expect(payeeUrl(PAYEE)).toBe(`/tax-documents/${PAYEE}`);
        expect(newDraftUrl(PAYEE)).toBe(`/tax-documents/${PAYEE}/w9-forms/create`);
        expect(draftsUrl(PAYEE)).toBe(`/tax-documents/${PAYEE}/w9-forms`);
        expect(formUrl(DRAFT, '/sign')).toBe(`/tax-documents/w9-forms/${DRAFT}/sign`);
    });

    it('shapes a taxpayer number as it is typed, and only by its digits', () => {
        expect(formatTin('ssn')('123456789')).toBe('123-45-6789');
        expect(formatTin('ssn')('12-3')).toBe('123');
        expect(formatTin('ein')('123456789')).toBe('12-3456789');
        expect(formatTin('ein')('12ab34567890000')).toBe('12-3456789');
        expect(formatTin('ein')('')).toBe('');
    });

    it('lists what a draft still lacks before it can be signed', () => {
        expect(signingGaps(w9())).toEqual([]);
        expect(
            signingGaps(w9({ name: ' ', city: null, masked_tin: null })).map((g) => g.field),
        ).toEqual(['name', 'city', 'tin']);
        // The LLC code and the "other" text are needed only for their own box.
        expect(signingGaps(w9({ tax_classification: 'llc' })).map((gap) => gap.field)).toEqual([
            'llc_classification',
        ]);
        expect(signingGaps(w9({ tax_classification: 'other' })).map((gap) => gap.field)).toEqual([
            'other_classification',
        ]);
        expect(signingGaps(w9({ tax_classification: 'llc', llc_classification: 'S' }))).toEqual([]);
    });
});

describe('W-9 schema', () => {
    const base = w9Form(w9());

    it('lets an empty draft be saved, since only signing needs the fields', () => {
        expect(w9Schema.safeParse(w9Form(null)).success).toBe(true);
    });

    it('checks the shapes the server checks', () => {
        const accepts = (change: Partial<typeof base>) =>
            w9Schema.safeParse({ ...base, ...change }).success;

        expect(accepts({ state: 'TX' })).toBe(true);
        expect(accepts({ state: 'Texas' })).toBe(false);
        expect(accepts({ zip_code: '77000-1234' })).toBe(true);
        expect(accepts({ zip_code: '7700' })).toBe(false);
        expect(accepts({ exempt_payee_code: '12345678901' })).toBe(false);
        expect(accepts({ requester_name_address: 'x'.repeat(501) })).toBe(false);
    });

    it('ignores the number while the stored one is kept', () => {
        expect(w9Schema.safeParse({ ...base, number_mode: 'keep', tin: '12' }).success).toBe(true);
    });

    it('needs the type and nine digits together once a number is typed', () => {
        const issues = (change: Partial<typeof base>) => {
            const result = w9Schema.safeParse({ ...base, ...change });

            return result.success ? [] : result.error.issues.map((issue) => issue.path[0]);
        };

        expect(issues({ number_mode: 'optional', tin_type: '', tin: '' })).toEqual([]);
        expect(issues({ number_mode: 'optional', tin_type: '', tin: '123-45-6789' })).toEqual([
            'tin_type',
        ]);
        expect(issues({ number_mode: 'optional', tin_type: 'ssn', tin: '123-45' })).toEqual([
            'tin',
        ]);
        expect(issues({ number_mode: 'replace', tin_type: '', tin: '' })).toEqual([
            'tin_type',
            'tin',
        ]);
        expect(issues({ number_mode: 'replace', tin_type: 'ein', tin: '12-3456789' })).toEqual([]);
    });

    it('starts from the form it is given, keeping the number it cannot see', () => {
        expect(w9Form(w9())).toMatchObject({ number_mode: 'keep', tin: '', tin_type: 'ein' });
        expect(w9Form(w9({ masked_tin: null, tin_type: null }))).toMatchObject({
            number_mode: 'optional',
            tin_type: '',
        });
        expect(w9Form(w9({ tax_classification: 'llc', llc_classification: 'S' }))).toMatchObject({
            tax_classification: 'llc',
            llc_classification: 'S',
        });
    });

    it('sends the number only when one was typed, and never the screen’s own mode', () => {
        const typed = {
            ...base,
            number_mode: 'replace' as const,
            tin_type: 'ssn' as const,
            tin: '123-45-6789',
        };

        expect(w9Payload(base)).not.toHaveProperty('tin');
        expect(w9Payload(base)).not.toHaveProperty('tin_type');
        expect(w9Payload(base)).not.toHaveProperty('number_mode');
        expect(w9Payload(typed)).toMatchObject({ tin_type: 'ssn', tin: '123-45-6789' });
        expect(w9Payload(typed)).not.toHaveProperty('number_mode');
        // Nothing typed: the stored number is not mentioned, so the server keeps it.
        expect(w9Payload({ ...typed, tin: '', tin_type: '' })).not.toHaveProperty('tin');
    });
});

describe('payee and signing schemas', () => {
    it('asks for a name for every kind but the company', () => {
        expect(payeeSchema.safeParse({ kind: 'company', display_name: '' }).success).toBe(true);
        expect(payeeSchema.safeParse({ kind: 'vendor', display_name: '' }).success).toBe(false);
        expect(payeeSchema.safeParse({ kind: 'individual', display_name: 'A' }).success).toBe(true);
        expect(renameSchema.safeParse({ display_name: ' ' }).success).toBe(false);
        expect(newPayee(false).kind).toBe('company');
        expect(newPayee(true).kind).toBe('vendor');
    });

    it('needs a PDF scan, who signed it and when', () => {
        const pdf = (name: string, bytes = 8) =>
            new File([new Uint8Array(bytes)], name, { type: 'application/pdf' });
        const accepts = (change: Partial<ReturnType<typeof newSignedCopy>>) =>
            signedCopySchema.safeParse({
                ...newSignedCopy(),
                signed_by_name: 'Vendor Owner',
                signed_on: '2026-12-01',
                ...change,
            }).success;

        expect(accepts({ file: pdf('scan.pdf') })).toBe(true);
        expect(accepts({ file: pdf('scan.PDF') })).toBe(true);
        expect(accepts({ file: null })).toBe(false);
        expect(accepts({ file: pdf('scan.png') })).toBe(false);
        expect(accepts({ file: pdf('big.pdf', 10 * 1024 * 1024 + 1) })).toBe(false);
        expect(accepts({ file: pdf('scan.pdf'), signed_by_name: ' ' })).toBe(false);
        expect(accepts({ file: pdf('scan.pdf'), signed_on: '' })).toBe(false);
    });

    it('refuses a date signed that has not arrived yet in the company zone', () => {
        const scan = new File([new Uint8Array(8)], 'scan.pdf', { type: 'application/pdf' });
        const accepts = (signedOn: string) =>
            signedCopySchemaFor('America/Chicago').safeParse({
                file: scan,
                signed_by_name: 'Vendor Owner',
                signed_on: signedOn,
            }).success;

        // 02:30 UTC on the 12th is still the evening of the 11th in Chicago.
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-12-12T02:30:00Z'));

        try {
            expect(accepts('2026-12-11')).toBe(true);
            expect(accepts('2026-12-01')).toBe(true);
            // The form was issued in March 2024.
            expect(accepts('2024-02-29')).toBe(false);
            expect(accepts('2026-12-12')).toBe(false);
            // The shape is still the base schema's to refuse.
            expect(accepts('')).toBe(false);
        } finally {
            vi.useRealTimers();
        }
    });

    it('needs a drawing and the acceptance, and bounds what the server decodes', () => {
        const base = {
            ...newSigning(),
            signature_image: 'data:image/png;base64,AAAA',
        };

        expect(signingSchema.safeParse({ ...base, certification: true }).success).toBe(true);
        expect(signingSchema.safeParse(base).success).toBe(false);
        expect(
            signingSchema.safeParse({ ...base, certification: true, signature_image: null })
                .success,
        ).toBe(false);
        expect(
            signingSchema.safeParse({
                ...base,
                certification: true,
                signature_image: 'x'.repeat(300_001),
            }).success,
        ).toBe(false);
    });
});

describe('useW9Download', () => {
    const blob = new Blob(['%PDF-1.7']);

    it('saves the file under the name the server gave it', async () => {
        downloadFile.mockResolvedValue({ blob, filename: 'w-9-v2-draft.pdf' });
        const { result } = renderHook(() => useW9Download());

        await result.current.download(w9());

        expect(downloadFile.mock.calls[0]?.[0]).toBe(`/tax-documents/w9-forms/${DRAFT}/pdf`);
        expect(saveFile).toHaveBeenCalledWith(blob, 'w-9-v2-draft.pdf', 'w-9-v2.pdf');
        await waitFor(() => expect(result.current.pendingUuid).toBeNull());
        expect(result.current.error).toBeNull();
    });

    it('says why a refusal happened, in product copy and never the server’s own words', async () => {
        downloadFile.mockRejectedValue(new HttpRequestError('Forbidden by gate X', 403));
        const { result } = renderHook(() => useW9Download());

        await result.current.download(w9());

        await waitFor(() =>
            expect(result.current.error).toBe('You do not have permission to take this form.'),
        );
        expect(saveFile).not.toHaveBeenCalled();
    });

    it('words a throttle itself instead of repeating the framework', async () => {
        downloadFile.mockRejectedValue(new HttpRequestError('Too Many Attempts.', 429));
        const { result } = renderHook(() => useW9Download());

        await result.current.download(w9());

        await waitFor(() =>
            expect(result.current.error).toBe('Too many downloads. Wait a minute and try again.'),
        );
    });

    it('reports a dropped connection and lets the user try again', async () => {
        downloadFile.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        const { result } = renderHook(() => useW9Download());

        await result.current.download(w9());
        await waitFor(() => expect(result.current.error).toContain('could not reach the server'));

        downloadFile.mockResolvedValue({ blob, filename: null });
        await result.current.download(w9());

        await waitFor(() => expect(result.current.error).toBeNull());
        expect(saveFile).toHaveBeenCalledTimes(1);
    });
});

describe('TaxDocuments Index', () => {
    const index = (props: Partial<Parameters<typeof PayeesIndex>[0]> = {}) => (
        <PayeesIndex
            payees={list([
                payee({ current_form: signed }),
                payee({ uuid: DRAFT, display_name: 'Second Vendor', kind: 'individual' }),
            ])}
            filters={filters}
            companyPayeeExists={false}
            canCreate
            canView
            {...props}
        />
    );

    it('has no structural accessibility violations and announces the result count', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('2 payees match the current view.');
        expect(screen.getByRole('link', { name: 'Sample Vendor' }).getAttribute('href')).toBe(
            `/tax-documents/${PAYEE}`,
        );
        expect(container.textContent).toContain('Version 1, November 20, 2026');
        expect(container.textContent).toContain('None signed yet');
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('does not offer to add a payee without the right to', () => {
        render(index({ canCreate: false }));

        expect(screen.queryByRole('button', { name: /Add payee/ })).toBeNull();
    });

    it('does not link a row the user may not open', () => {
        render(index({ canView: false }));

        expect(screen.queryByRole('link', { name: 'Sample Vendor' })).toBeNull();
        expect(screen.getByText('Sample Vendor')).toBeTruthy();
    });

    it('asks for a name only when the payee has none of its own', async () => {
        render(index({ companyPayeeExists: true }));
        fireEvent.click(screen.getByRole('button', { name: /Add payee/ }));

        const dialog = await screen.findByRole('dialog');

        // The company is taken: the form opens on a vendor and says so.
        expect(dialog.textContent).toContain('Already added.');
        expect(dialog.querySelector('input[name="display_name"]')).not.toBeNull();

        fireEvent.change(dialog.querySelector('input[name="display_name"]') as HTMLInputElement, {
            target: { value: 'New Vendor' },
        });
        submitForm(dialog);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe('/tax-documents');

        const transform = formTransform.mock.calls[0]?.[0];

        expect(transform?.({ kind: 'vendor', display_name: 'New Vendor' })).toEqual({
            kind: 'vendor',
            display_name: 'New Vendor',
        });
        // The company's name is read from its own record, never sent.
        expect(transform?.({ kind: 'company', display_name: 'Ignored' })).toEqual({
            kind: 'company',
        });
    });

    it('refuses to add a payee without a name', async () => {
        render(index({ companyPayeeExists: true }));
        fireEvent.click(screen.getByRole('button', { name: /Add payee/ }));

        const dialog = await screen.findByRole('dialog');

        submitForm(dialog);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Enter the name')).length).toBeGreaterThan(0);
    });

    it('shows a refused filter instead of passing off stale rows', () => {
        page.props.errors = { kind: 'The selected kind is invalid.' };
        render(index());

        expect(screen.getByRole('alert').textContent).toContain('The selected kind is invalid.');
    });
});

describe('TaxDocuments Show', () => {
    const history = payee({ current_form: signed, forms: [w9(), signed] });
    const show = (props: Partial<Parameters<typeof PayeeShow>[0]> = {}) => (
        <PayeeShow
            payee={history}
            abilities={[draftRights, rights(SIGNED, { download: true })]}
            canCreateDraft={false}
            canRename
            formTimezone="America/Chicago"
            {...props}
        />
    );

    it('has no structural accessibility violations', async () => {
        const { container } = render(show());

        expect(container.textContent).toContain(
            'Version 1, signed November 20, 2026 by Ada Lovelace.',
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('shows the taxpayer number masked and nothing that could be the whole number', () => {
        const { container } = render(show());

        expect(container.textContent).toContain('**-***4321');
        expect(container.textContent).not.toMatch(/\d{9}|\d{2}-\d{7}|\d{3}-\d{2}-\d{4}/);
    });

    it('offers only what the server allowed on each version', () => {
        render(show());

        expect(screen.getByRole('button', { name: 'Preview PDF of version 2' })).toBeTruthy();
        expect(screen.getByRole('button', { name: /Edit version 2/ }).getAttribute('href')).toBe(
            `/tax-documents/w9-forms/${DRAFT}/edit`,
        );
        expect(
            screen.getByRole('button', { name: /Sign on screen version 2/ }).getAttribute('href'),
        ).toBe(`/tax-documents/w9-forms/${DRAFT}/sign`);
        expect(screen.getByRole('button', { name: /File signed copy of version 2/ })).toBeTruthy();
        expect(screen.getByRole('button', { name: /Delete draft version 2/ })).toBeTruthy();
        // A signed version can be taken, and nothing else.
        expect(screen.getByRole('button', { name: 'Download PDF of version 1' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Edit version 1/ })).toBeNull();
        expect(screen.queryByRole('button', { name: /Delete draft version 1/ })).toBeNull();
    });

    it('shows no action for a version the server said nothing about', () => {
        render(show({ abilities: [] }));

        expect(screen.queryByRole('button', { name: /PDF/ })).toBeNull();
        expect(screen.queryByRole('button', { name: /Edit/ })).toBeNull();
        expect(screen.queryByRole('button', { name: /Delete/ })).toBeNull();
    });

    it('starts the next version, or the first, only when allowed', () => {
        const { unmount } = render(show({ canCreateDraft: true }));

        expect(
            screen.getByRole('button', { name: 'Start a new version' }).getAttribute('href'),
        ).toBe(`/tax-documents/${PAYEE}/w9-forms/create`);
        unmount();

        render(show({ payee: payee(), abilities: [], canCreateDraft: true, canRename: false }));

        expect(screen.getByRole('button', { name: 'Start a W-9' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Rename' })).toBeNull();
        expect(document.body.textContent).toContain('No signed W-9 yet.');
    });

    it('deletes a draft only after confirming', async () => {
        render(show());
        fireEvent.click(screen.getByRole('button', { name: /Delete draft version 2/ }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Delete draft',
        );

        fireEvent.click(confirm as HTMLButtonElement);

        expect(destroy.mock.calls[0]?.[0]).toBe(`/tax-documents/w9-forms/${DRAFT}`);
    });

    it('takes the PDF without leaving the page, and says why when it cannot', async () => {
        downloadFile.mockRejectedValueOnce(new HttpRequestError('Too many downloads.', 429));
        render(show());

        fireEvent.click(screen.getByRole('button', { name: 'Preview PDF of version 2' }));

        expect((await screen.findByRole('alert')).textContent).toContain('Too many downloads.');
        expect(downloadFile.mock.calls[0]?.[0]).toBe(`/tax-documents/w9-forms/${DRAFT}/pdf`);
    });

    it('files a signed copy as multipart, with the file, who signed it and when', async () => {
        render(show());
        fireEvent.click(screen.getByRole('button', { name: /File signed copy of version 2/ }));

        const dialog = await screen.findByRole('dialog');
        const scan = new File([new Uint8Array(8)], 'scan.pdf', { type: 'application/pdf' });

        fireEvent.change(dialog.querySelector('input[type="file"]') as HTMLInputElement, {
            target: { files: [scan] },
        });
        fireEvent.change(dialog.querySelector('input[name="signed_by_name"]') as HTMLInputElement, {
            target: { value: 'Vendor Owner' },
        });
        fireEvent.change(dialog.querySelector('input[name="signed_on"]') as HTMLInputElement, {
            target: { value: '2026-12-01' },
        });
        submitForm(dialog);

        await waitFor(() => expect(formPost).toHaveBeenCalledTimes(1));
        expect(formPost.mock.calls[0]?.[0]).toBe(`/tax-documents/w9-forms/${DRAFT}/signed-copy`);
        expect(formPost.mock.calls[0]?.[1].forceFormData).toBe(true);
        // The page stays, so focus has somewhere to go once the button is gone.
        expect(formPost.mock.calls[0]?.[1].preserveState).toBe(true);

        act(() => formPost.mock.calls[0]?.[1].onSuccess?.());
        await waitFor(() =>
            expect(document.activeElement).toBe(screen.getByRole('heading', { name: 'Versions' })),
        );
    });

    it('refuses a date signed in the future before anything is sent', async () => {
        render(show());
        fireEvent.click(screen.getByRole('button', { name: /File signed copy of version 2/ }));

        const dialog = await screen.findByRole('dialog');
        const scan = new File([new Uint8Array(8)], 'scan.pdf', { type: 'application/pdf' });

        fireEvent.change(dialog.querySelector('input[type="file"]') as HTMLInputElement, {
            target: { files: [scan] },
        });
        fireEvent.change(dialog.querySelector('input[name="signed_by_name"]') as HTMLInputElement, {
            target: { value: 'Vendor Owner' },
        });
        fireEvent.change(dialog.querySelector('input[name="signed_on"]') as HTMLInputElement, {
            target: { value: '2099-01-01' },
        });
        submitForm(dialog);

        expect(formPost).not.toHaveBeenCalled();
        expect(
            (await screen.findAllByText('The date signed cannot be in the future')).length,
        ).toBeGreaterThan(0);
    });

    it('renames a payee only with a name that changed', async () => {
        render(show());
        fireEvent.click(screen.getByRole('button', { name: /Rename/ }));

        const dialog = await screen.findByRole('dialog');
        const name = dialog.querySelector('input[name="display_name"]') as HTMLInputElement;
        const save = within(dialog).getByRole('button', { name: 'Save name' });

        // Unchanged: nothing to save.
        expect(name.value).toBe('Sample Vendor');
        expect((save as HTMLButtonElement).disabled).toBe(true);

        fireEvent.change(name, { target: { value: '   ' } });
        submitForm(dialog);

        expect(formPut).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Enter the name')).length).toBeGreaterThan(0);

        fireEvent.change(name, { target: { value: 'Renamed Vendor' } });
        submitForm(dialog);

        await waitFor(() => expect(formPut).toHaveBeenCalledTimes(1));
        expect(formPut.mock.calls[0]?.[0]).toBe(payeeUrl(PAYEE));
        expect(formPut.mock.calls[0]?.[1].preserveState).toBe(true);
    });

    it('offers no rename where the server said there is none', () => {
        render(show({ canRename: false }));

        expect(screen.queryByRole('button', { name: /Rename/ })).toBeNull();
    });
});

describe('TaxDocuments Create and Edit', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(<CreateDraft payee={payee()} />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('has no structural accessibility violations when editing, with a stored number', async () => {
        const { container } = render(<EditDraft payee={payee()} form={w9()} />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('saves a new draft under the payee, sending the numberless payload when none was typed', () => {
        const { container } = render(<CreateDraft payee={payee()} />);

        fireEvent.change(screen.getByRole('textbox', { name: /^Name/ }), {
            target: { value: 'Sample Vendor LLC' },
        });
        submitForm(container);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe(`/tax-documents/${PAYEE}/w9-forms`);
        expect(formTransform.mock.calls[0]?.[0]).toBe(w9Payload);
    });

    it('starts a new version from the signed one and carries its number over unseen', () => {
        const { container } = render(<CreateDraft payee={payee({ current_form: signed })} />);

        expect(container.textContent).toContain('This starts as a copy of version 1');
        expect(screen.getByRole('textbox', { name: /^Name/ }).getAttribute('value')).toBe(
            'Example Company LLC',
        );
        expect(container.textContent).toContain('**-***4321');
        expect(container.querySelector('input[name="tin"]')).toBeNull();
    });

    it('saves a new version unchanged, by its button', () => {
        render(<CreateDraft payee={payee({ current_form: signed })} />);

        fireEvent.click(screen.getByRole('button', { name: 'Create draft' }));

        expect(formPost).toHaveBeenCalledTimes(1);
    });

    it('keeps the button off for a first draft nobody has typed in', () => {
        render(<CreateDraft payee={payee()} />);

        fireEvent.click(screen.getByRole('button', { name: 'Create draft' }));

        expect(formPost).not.toHaveBeenCalled();
    });

    it('updates an existing draft in place', () => {
        const { container } = render(<EditDraft payee={payee()} form={w9()} />);

        submitForm(container);

        expect(formPut).toHaveBeenCalledTimes(1);
        expect(formPut.mock.calls[0]?.[0]).toBe(`/tax-documents/w9-forms/${DRAFT}`);
        expect(formPost).not.toHaveBeenCalled();
    });

    it('replaces the stored number only on request, and then needs all of it', async () => {
        const { container } = render(<EditDraft payee={payee()} form={w9()} />);

        fireEvent.click(screen.getByRole('button', { name: 'Replace the number' }));

        const number = container.querySelector('input[name="tin"]') as HTMLInputElement;

        expect(number.getAttribute('autocomplete')).toBe('off');
        submitForm(container);

        expect(formPut).not.toHaveBeenCalled();
        expect(
            (await screen.findAllByText('Enter the nine digits of the number')).length,
        ).toBeGreaterThan(0);

        fireEvent.click(screen.getByRole('button', { name: 'Keep the stored number' }));

        expect(container.querySelector('input[name="tin"]')).toBeNull();
        expect(container.textContent).toContain('**-***4321');
    });

    it('moves focus to whatever replaces the pressed number button', () => {
        render(<EditDraft payee={payee()} form={w9()} />);

        fireEvent.click(screen.getByRole('button', { name: 'Replace the number' }));
        expect(document.activeElement).toBe(
            screen.getByRole('radio', { name: 'Social security number' }),
        );

        fireEvent.click(screen.getByRole('button', { name: 'Keep the stored number' }));
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Replace the number' }),
        );
    });

    it('announces the save from outside the form, which is inert meanwhile', () => {
        const { container } = render(<EditDraft payee={payee()} form={w9()} />);

        act(() => formStore.set({ processing: true }));

        const status = screen.getByRole('status');
        expect(status.textContent).toBe('Saving…');
        expect(container.querySelector('form')?.contains(status)).toBe(false);
    });

    it('shapes a number as it is typed for the type that was chosen', () => {
        const { container } = render(
            <EditDraft payee={payee()} form={w9({ masked_tin: null, tin_type: null })} />,
        );

        fireEvent.click(screen.getByRole('radio', { name: 'Employer identification number' }));
        const number = container.querySelector('input[name="tin"]') as HTMLInputElement;

        fireEvent.change(number, { target: { value: '123456789' } });

        expect(number.value).toBe('12-3456789');
    });

    it('shows the server’s refusal for the whole draft, which no field owns', () => {
        formStore.set({ errors: { payee: 'This payee already has a draft.' } });
        render(<CreateDraft payee={payee()} />);

        expect(screen.getByRole('alert').textContent).toContain('This payee already has a draft.');
    });
});

describe('TaxDocuments Sign', () => {
    const sign = (props: Partial<Parameters<typeof SignDraft>[0]> = {}) => (
        <SignDraft
            payee={payee({ kind: 'company', display_name: 'Example Co' })}
            form={w9()}
            certification={certification}
            signerName="Ada Lovelace"
            {...props}
        />
    );

    it('has no structural accessibility violations', async () => {
        const { container } = render(sign());

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('shows the wording, who signs, and what is being signed', () => {
        const { container } = render(sign());

        expect(container.textContent).toContain('Under penalties of perjury, I certify that:');
        expect(container.textContent).toContain('Signing as Ada Lovelace');
        // The account signs; there is nothing to type a name into.
        expect(container.querySelector('input[name="signed_by_name"]')).toBeNull();
        expect(container.textContent).toContain('**-***4321');
    });

    it('crosses out item 2 when the form is under backup withholding', () => {
        render(sign({ certification: { ...certification, item2_struck: true } }));

        expect(screen.getByText(/^2\. I am not subject/).className).toContain('line-through');
        expect(screen.getByText(/^1\. The number shown/).className).not.toContain('line-through');
    });

    it('does not sign without the acceptance and a drawing', async () => {
        const { container } = render(sign());

        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Draw your signature')).length).toBeGreaterThan(0);
        expect(
            (await screen.findAllByText('Accept the certification to sign')).length,
        ).toBeGreaterThan(0);
    });

    it('says each error once, and takes the reader to the pad from the summary', async () => {
        const { container } = render(sign());

        submitForm(container);

        expect(await screen.findAllByText('Draw your signature')).toHaveLength(1);
        expect(screen.getAllByText('Accept the certification to sign')).toHaveLength(1);
        const pad = screen.getByRole('img', { name: 'Signature drawing area' });
        const describedBy = pad.getAttribute('aria-describedby') ?? '';
        expect(document.getElementById(describedBy)?.textContent).toBe('Draw your signature');

        fireEvent.click(screen.getByRole('button', { name: 'Signature' }));
        expect(document.activeElement).toBe(pad);
    });

    it('asks before another page throws the signature away', () => {
        render(sign());
        fireEvent.click(screen.getByRole('checkbox', { name: /I have read the certification/ }));
        const preventDefault = vi.fn<() => void>();
        const listener = routerOn.mock.calls.filter(([type]) => type === 'before').at(-1)?.[1];

        act(() =>
            listener?.({
                detail: { visit: { url: new URL('/dashboard', window.location.origin) } },
                preventDefault,
            }),
        );

        expect(preventDefault).toHaveBeenCalledTimes(1);
        expect(screen.getByRole('dialog')).toBeTruthy();
    });

    it('announces the signing from outside the form, which is inert meanwhile', () => {
        const { container } = render(sign());

        act(() => formStore.set({ processing: true }));

        const status = screen.getByRole('status');
        expect(status.textContent).toBe('Signing…');
        expect(container.querySelector('form')?.contains(status)).toBe(false);
    });

    it('signs with the drawing and the hashes of the wording and draft that were shown', async () => {
        const { container } = render(sign());

        fireEvent.click(screen.getByRole('checkbox', { name: /I have read the certification/ }));
        // The pen lifting is outside React's event system, so the update is flushed explicitly.
        act(() => pads[0]?.stroke());
        submitForm(container);

        await waitFor(() => expect(formPost).toHaveBeenCalledTimes(1));
        expect(formPost.mock.calls[0]?.[0]).toBe(`/tax-documents/w9-forms/${DRAFT}/sign`);
        const transform = formTransform.mock.calls[0]?.[0];
        expect(transform?.({ certification: true })).toEqual({
            certification: true,
            certification_sha256: certification.sha256,
            draft_sha256: certification.draft_sha256,
        });
    });

    it('signs what the page now shows after the wording was refused, once accepted again', async () => {
        const view = render(sign());
        const accept = () =>
            screen.getByRole('checkbox', { name: /I have read the certification/ });

        fireEvent.click(accept());
        act(() => pads[0]?.stroke());
        submitForm(view.container);
        await waitFor(() => expect(formPost).toHaveBeenCalledTimes(1));

        const newer = { ...certification, sha256: 'c'.repeat(64) };
        view.rerender(sign({ certification: newer }));
        act(() =>
            formPost.mock.calls[0]?.[1].onError?.({ certification_sha256: 'Read it again.' }),
        );
        expect(accept().getAttribute('aria-checked')).toBe('false');

        fireEvent.click(accept());
        submitForm(view.container);
        await waitFor(() => expect(formPost).toHaveBeenCalledTimes(2));
        expect(formTransform.mock.calls[1]?.[0]({ certification: true })).toMatchObject({
            certification_sha256: newer.sha256,
        });
    });

    it('asks for the acceptance again when the draft changed underneath the signer', async () => {
        const { container } = render(sign());
        const accept = () =>
            screen.getByRole('checkbox', { name: /I have read the certification/ });

        fireEvent.click(accept());
        act(() => pads[0]?.stroke());
        submitForm(container);
        await waitFor(() => expect(formPost).toHaveBeenCalledTimes(1));

        const options = formPost.mock.calls[0]?.[1];
        act(() => options?.onError?.({ draft_sha256: 'The draft changed.' }));

        expect(accept().getAttribute('aria-checked')).toBe('false');
    });

    it('has no structural accessibility violations for an unfinished draft', async () => {
        const { container } = render(sign({ form: w9({ name: null }) }));

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('sends the signer to complete an unfinished draft instead of showing a pad', () => {
        const { container } = render(sign({ form: w9({ name: null, masked_tin: null }) }));

        expect(container.textContent).toContain('This draft is not ready to sign');
        const gaps = within(screen.getByRole('list'));

        expect(gaps.getByText('Name')).toBeTruthy();
        expect(gaps.getByText('Taxpayer identification number')).toBeTruthy();
        expect(
            screen.getByRole('button', { name: 'Complete the draft' }).getAttribute('href'),
        ).toBe(`/tax-documents/w9-forms/${DRAFT}/edit`);
        expect(container.querySelector('canvas')).toBeNull();
    });
});
