// @vitest-environment jsdom
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import { HttpRequestError } from '@/lib/http';
import { formState, poll, submitted } from '@/test/inertiaDouble';
import { Trash2, UserRound } from 'lucide-react';
import ClaimEditForm from './components/ClaimEditForm';
import ClaimErrorSummary from './components/ClaimErrorSummary';
import ClaimIcon from './components/ClaimIcon';
import ClaimIndex from './components/ClaimIndex';
import ClaimShow from './components/ClaimShow';
import ClaimWizard from './components/ClaimWizard';
import CompanyFields from './components/CompanyFields';
import ReviewStep from './components/ReviewStep';
import { errorTarget, SIGNER_ROLES, stepOfField, type ClaimDetail } from './definitions';
import {
    claimSchema,
    claimValues,
    emptyClaim,
    toCreatePayload,
    toUpdatePayload,
    type ClaimFormValues,
} from './schemas/claim';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

const { requestJson } = vi.hoisted(() => ({
    requestJson: vi.fn<(path: string, options?: { signal?: AbortSignal }) => Promise<unknown>>(),
}));

vi.mock('@/lib/http', async (original) => ({
    ...(await original<typeof import('@/lib/http')>()),
    requestJson,
}));

beforeAll(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    Element.prototype.scrollIntoView = () => undefined;
});

beforeEach(() => {
    requestJson.mockResolvedValue([]);
});

afterEach(() => {
    cleanup();
    vi.clearAllMocks();
    formState.processing = false;
    formState.isDirty = false;
    vi.useRealTimers();
});

const withQueries = (node: React.ReactNode) =>
    render(
        <QueryClientProvider
            client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
        >
            {node}
        </QueryClientProvider>,
    );

const NEW_PERSON = {
    first_name: 'Maria',
    last_name: 'Lopez',
    email: 'maria.lopez@example.com',
    cell_phone: '(713) 555-0142',
};

const filled = (): ClaimFormValues => ({
    ...emptyClaim(),
    claimant: { uuid: '', draft: NEW_PERSON, label: 'Maria Lopez' },
    co_owner: { uuid: 'c-2', draft: null, label: 'Carlos Lopez' },
    new_property: { ...emptyClaim().new_property, address: '10 Main St' },
    insurance_company: {
        uuid: '',
        draft: { name: 'Acme Mutual', phone: '', email: '', website: '', address: '' },
        label: 'Acme Mutual',
    },
    public_company: { uuid: 'p-1', draft: null, label: 'Claim Helpers' },
    policy_number: 'POL-1',
    claim_status_uuid: 's-1',
    type_damage_uuid: 't-1',
});

const issues = (step: Parameters<typeof claimSchema>[0], values: ClaimFormValues): string[] => {
    const result = claimSchema(step).safeParse(values);

    return result.success ? [] : result.error.issues.map((issue) => issue.path.join('.'));
};

const DETAIL: ClaimDetail = {
    summary: {
        uuid: 'claim-1',
        claim_internal_id: 'AQ-000123',
        claim_number: null,
        policy_number: 'POL-1',
        date_of_loss: null,
        claim_status: { value: 's-1', label: 'Drafting' },
        claim_status_color: null,
        type_damage: { value: 't-1', label: 'Water damage' },
        customer: { value: 'c-1', label: 'Maria Lopez' },
        property: { value: 'h-1', label: '10 Main St' },
        insurance_company: { value: 'i-1', label: 'Acme Mutual' },
        referred_by: { value: 'u-1', label: 'John Doe' },
        created_at: null,
        updated_at: '2026-12-17T10:00:00+00:00',
        deleted_at: null,
    },
    customer_email: 'maria.lopez@example.com',
    customer_cell_phone: '+17135550142',
    public_company: null,
    mortgage_company: null,
    description_of_loss: null,
    damage_description: null,
    scope_of_work: null,
    number_of_floors: null,
    claim_date: null,
    work_date: null,
    customer_reviewed: null,
    causes_of_loss: [],
    alliances: [],
    public_adjuster: null,
    agreement_ready: false,
    signers: [{ customer_uuid: 'c-1', name: 'Maria Lopez', role: 'owner', is_claimant: true }],
};

describe('claim rules', () => {
    it('asks each step only for its own fields', () => {
        expect(issues('customer', emptyClaim())).toEqual(['customer_uuid']);
        expect(issues('property', emptyClaim())).toEqual(['property.address']);
        expect(issues('companies', emptyClaim())).toEqual([]);
        expect(issues('details', emptyClaim())).toEqual([
            'policy_number',
            'claim_status_uuid',
            'type_damage_uuid',
        ]);
        expect(issues('review', filled())).toEqual([]);
    });

    it('wants a role when a new customer joins an existing property', () => {
        const values: ClaimFormValues = {
            ...filled(),
            property_mode: 'existing',
            property_uuid: 'h-1',
        };

        expect(issues('property', values)).toEqual(['customer_role']);
        expect(issues('property', { ...values, customer_role: 'co-owner' })).toEqual([]);
    });

    it('sends new people and companies inline and existing ones by uuid', () => {
        const payload = toCreatePayload(filled());

        expect(payload).toMatchObject({
            customer: NEW_PERSON,
            property: { address: '10 Main St' },
            signers: [{ role: 'co-owner', customer_uuid: 'c-2' }],
            insurance_company: { insurance_company_name: 'Acme Mutual' },
            public_company_uuid: 'p-1',
        });
        expect(payload).not.toHaveProperty('customer_uuid');
        expect(payload).not.toHaveProperty('property_uuid');
        expect(payload).not.toHaveProperty('mortgage_company_uuid');
        expect(payload).not.toHaveProperty('customer_role');
        // The server numbers and dates a new claim; the insurer's number has no field.
        expect(payload).not.toHaveProperty('claim_internal_id');
        expect(payload).not.toHaveProperty('claim_number');
        expect(payload).not.toHaveProperty('claim_date');
        expect(payload).not.toHaveProperty('work_date');
    });

    it('updates only what changed and clears a removed company', () => {
        const opened = claimValues(DETAIL);
        const payload = toUpdatePayload(
            { ...opened, insurance_company: null },
            opened,
            DETAIL.summary.updated_at,
        );

        expect(payload).toMatchObject({
            insurance_company_uuid: null,
            updated_at: DETAIL.summary.updated_at,
        });
        expect(payload).not.toHaveProperty('customer_uuid');
        expect(payload).not.toHaveProperty('property_uuid');
        expect(payload).not.toHaveProperty('customer');
        expect(payload).toMatchObject({ claim_date: null, work_date: null });
        expect(payload).not.toHaveProperty('claim_internal_id');
        expect(payload).not.toHaveProperty('claim_number');
    });

    it('sends a refused field back to the step that shows it', () => {
        expect(stepOfField('customer.email')).toBe('customer');
        expect(stepOfField('signers.0.customer.cell_phone')).toBe('customer');
        expect(stepOfField('customer_role')).toBe('property');
        expect(stepOfField('property.address')).toBe('property');
        expect(stepOfField('insurance_company.insurance_company_name')).toBe('companies');
        expect(stepOfField('claim_internal_id')).toBe('review');
        expect(stepOfField('claim_date')).toBe('details');
        expect(stepOfField('cause_of_loss_uuids.0')).toBe('damage');
    });
});

describe('claim wizard', () => {
    it('holds a step until it is valid, keeping a new customer in the draft', async () => {
        const { container } = withQueries(<ClaimWizard canAssign={false} />);
        const next = (name: RegExp) => fireEvent.click(screen.getByRole('button', { name }));

        next(/continue to property/i);

        expect((await screen.findAllByText('Choose or add the customer')).length).toBeGreaterThan(
            0,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Choose customer' }));
        const dialog = screen.getByRole('dialog');
        fireEvent.change(within(dialog).getByLabelText(/first name/i), {
            target: { value: 'Maria' },
        });
        fireEvent.change(within(dialog).getByLabelText(/last name/i), {
            target: { value: 'Lopez' },
        });
        fireEvent.change(within(dialog).getByLabelText(/email address/i), {
            target: { value: 'maria.lopez@example.com' },
        });
        fireEvent.change(within(dialog).getByLabelText(/mobile phone/i), {
            target: { value: '7135550142' },
        });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Add customer' }));

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        expect(screen.getAllByText('Maria Lopez').length).toBeGreaterThan(0);
        // Nothing was written: the person travels with the claim.
        expect(submitted).not.toHaveBeenCalled();
        expect(await a11yViolations(container)).toEqual([]);

        next(/continue to property/i);

        expect(await screen.findByRole('heading', { name: 'Property' })).toBeTruthy();
    }, 15_000);

    it('adds a company that is not listed from the shared dialog', async () => {
        const setField = vi.fn<(field: string, value: unknown) => void>();
        render(
            <CompanyFields
                form={{
                    data: emptyClaim(),
                    errorFor: () => undefined,
                    setField,
                    clearErrors: () => undefined,
                    disabled: false,
                }}
                errors={{}}
                alliances={[]}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Choose insurance company' }));
        const dialog = await screen.findByRole('dialog');
        fireEvent.click(within(dialog).getByRole('radio', { name: 'Not listed' }));
        fireEvent.change(within(dialog).getByLabelText(/company name/i), {
            target: { value: 'Acme Mutual' },
        });
        fireEvent.click(within(dialog).getByRole('button', { name: 'Add company' }));

        expect(setField).toHaveBeenCalledWith('insurance_company', {
            uuid: '',
            draft: { name: 'Acme Mutual', phone: '', email: '', website: '', address: '' },
            label: 'Acme Mutual',
        });
    });

    it('offers an Edit button for every step on the review', () => {
        const onEdit = vi.fn<(step: string) => void>();
        const data = filled();
        render(
            <ReviewStep
                form={{
                    data,
                    errorFor: () => undefined,
                    setField: () => undefined,
                    clearErrors: () => undefined,
                    disabled: false,
                }}
                catalogs={{ statuses: [], damageTypes: [], causes: [], alliances: [] }}
                onEdit={onEdit}
            />,
        );

        for (const step of ['customer', 'property', 'companies', 'claim details', 'damage']) {
            fireEvent.click(screen.getByRole('button', { name: `Edit ${step}` }));
        }

        expect(onEdit.mock.calls.map(([step]) => step)).toEqual([
            'customer',
            'property',
            'companies',
            'details',
            'damage',
        ]);
    });
});

/** Files a new customer and a new property, and stops on the companies step. */
const reachCompanies = async (): Promise<void> => {
    fireEvent.click(screen.getByRole('button', { name: 'Choose customer' }));
    const dialog = screen.getByRole('dialog');
    const type = (label: RegExp, value: string) =>
        fireEvent.change(within(dialog).getByLabelText(label), { target: { value } });

    type(/first name/i, 'Maria');
    type(/last name/i, 'Lopez');
    type(/email address/i, 'maria.lopez@example.com');
    type(/mobile phone/i, '7135550142');
    fireEvent.click(within(dialog).getByRole('button', { name: 'Add customer' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());

    fireEvent.click(screen.getByRole('button', { name: /continue to property/i }));
    await screen.findByRole('heading', { name: 'Property' });
    fireEvent.change(field('property.address'), { target: { value: '10 Main St' } });
    fireEvent.click(screen.getByRole('button', { name: /continue to companies/i }));
    await screen.findByRole('heading', { name: 'Companies' });
};

const field = (name: string): HTMLInputElement => {
    const control = document.querySelector<HTMLInputElement>(`[name="${name}"]`);

    if (control === null) {
        throw new Error(`No field named ${name}`);
    }

    return control;
};

const choose = async (name: string, option: string): Promise<void> => {
    const trigger = document.querySelector<HTMLElement>(`[data-field="${name}"]`);

    if (trigger === null) {
        throw new Error(`No select named ${name}`);
    }

    fireEvent.click(trigger);
    const item = await screen.findByRole('option', { name: option });
    fireEvent.pointerDown(item, { pointerType: 'mouse' });
    fireEvent.click(item);
    await waitFor(() => expect(trigger.textContent).toContain(option));
};

/** The summary at the top; a field's own message is an alert too. */
const errorSummary = (): HTMLElement => {
    const summary = screen
        .getByText(/please fix the following/i)
        .closest<HTMLElement>('[role="alert"]');

    if (summary === null) {
        throw new Error('No error summary');
    }

    return summary;
};

const answerCatalogs = (): void => {
    requestJson.mockImplementation(async (path: string) => {
        if (path.includes('claim-statuses')) {
            return [{ value: 's-1', label: 'Open' }];
        }

        return path.includes('type-damages') ? [{ value: 't-1', label: 'Water' }] : [];
    });
};

/** Walks a new claim to its review; the catalogues must answer. */
const reachReview = async (): Promise<void> => {
    await reachCompanies();
    fireEvent.click(screen.getByRole('button', { name: /continue to claim details/i }));
    await screen.findByRole('heading', { name: 'Claim details' });
    fireEvent.change(field('policy_number'), { target: { value: 'POL-1' } });
    await choose('claim_status_uuid', 'Open');
    await choose('type_damage_uuid', 'Water');
    fireEvent.click(screen.getByRole('button', { name: /continue to damage/i }));
    fireEvent.click(screen.getByRole('button', { name: /continue to review/i }));
    await screen.findByRole('button', { name: /create claim/i });
};

const shown = (name: string): string =>
    document.querySelector(`[data-field="${name}"]`)?.textContent ?? '';

describe('claim validation', () => {
    it('marks the alliance field at fault, not only the block', async () => {
        withQueries(<ClaimWizard canAssign={false} />);
        await reachCompanies();

        fireEvent.click(screen.getByRole('button', { name: /add alliance company/i }));
        fireEvent.click(screen.getByRole('button', { name: /continue to claim details/i }));
        await screen.findByText(/please fix the following/i);

        expect(
            document.querySelector('[data-error-for="alliances.0.alliance_company_uuid"]'),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-error-for="alliances.0.assignment_date"]'),
        ).not.toBeNull();
        expect(field('alliances.0.assignment_date').getAttribute('aria-invalid')).toBe('true');
        // The summary names each row field once, instead of repeating one message.
        const summary = within(errorSummary());
        expect(summary.getByRole('button', { name: 'Alliance 1 company' })).toBeTruthy();
        expect(summary.getByRole('button', { name: 'Alliance 1 assignment date' })).toBeTruthy();
        expect(summary.queryByRole('button', { name: /alliance companies/i })).toBeNull();
    }, 15_000);

    it('opens the step that blocks Create claim and focuses its error summary', async () => {
        answerCatalogs();
        withQueries(<ClaimWizard canAssign={false} />);
        await reachReview();

        // The stepper moves without checking, so a step can be left invalid.
        const steps = within(screen.getByRole('navigation', { name: 'Claim steps' }));
        fireEvent.click(steps.getByRole('button', { name: /claim details/i }));
        fireEvent.change(field('policy_number'), { target: { value: '' } });
        fireEvent.click(steps.getByRole('button', { name: /review/i }));
        fireEvent.click(screen.getByRole('button', { name: /create claim/i }));

        expect(steps.getByRole('button', { current: 'step' }).textContent).toContain(
            'Claim details',
        );
        expect(field('policy_number').getAttribute('aria-invalid')).toBe('true');
        await waitFor(() => expect(document.activeElement).toBe(errorSummary()));
        expect(submitted).not.toHaveBeenCalled();
    }, 15_000);

    it('focuses the reason when a save fails without a validation answer', async () => {
        answerCatalogs();
        withQueries(<ClaimWizard canAssign={false} />);
        await reachReview();

        submitted.mockImplementationOnce(() => {
            formState.processing = true;
        });
        fireEvent.click(screen.getByRole('button', { name: /create claim/i }));
        const options = submitted.mock.calls[0]?.[2];
        // First while the request is in flight, then when it has ended.
        act(() => void options?.onHttpException?.({ status: 500 }));
        act(() => {
            formState.processing = false;
            options?.onHttpException?.({ status: 403 });
        });

        expect(document.activeElement).toBe(
            screen.getByText(/no longer have permission/i).closest('[role="alert"]'),
        );
    }, 15_000);
});

describe('claim lists', () => {
    it('keeps the saved choices named when a list does not hold them', () => {
        const claim: ClaimDetail = {
            ...DETAIL,
            causes_of_loss: [{ value: 'k-1', label: 'Burst pipe' }],
            alliances: [
                {
                    alliance_company: { value: 'a-1', label: 'Partner Co' },
                    assignment_date: '2026-12-01',
                },
            ],
        };
        withQueries(<ClaimEditForm claim={claim} canAssign={false} />);

        expect(shown('claim_status_uuid')).toContain('Drafting');
        expect(shown('type_damage_uuid')).toContain('Water damage');
        expect(shown('cause_of_loss_uuids')).toContain('Burst pipe');
        expect(shown('alliances.0.alliance_company_uuid')).toContain('Partner Co');
    });

    it('says a list is loading instead of asking for a choice', async () => {
        requestJson.mockImplementation(() => new Promise(() => undefined));
        withQueries(<ClaimWizard canAssign={false} />);
        await reachCompanies();
        fireEvent.click(screen.getByRole('button', { name: /continue to claim details/i }));
        await screen.findByRole('heading', { name: 'Claim details' });

        expect(shown('claim_status_uuid')).toContain('Loading');
        expect(shown('type_damage_uuid')).toContain('Loading');
    }, 15_000);
});

describe('claim error summary', () => {
    it('names a nested server field and focuses the control that holds it', () => {
        render(
            <form>
                <ClaimErrorSummary
                    errors={{ 'customer.email': 'Taken.', 'signers.0.customer_uuid': 'Gone.' }}
                    nested={{}}
                    values={filled()}
                    submitAttempts={0}
                />
                <button type="button" data-field="customer_uuid">
                    claimant row
                </button>
                <button type="button" data-field="co_owner">
                    co-owner row
                </button>
            </form>,
        );

        fireEvent.click(screen.getByRole('button', { name: /^customer email: taken/i }));
        expect(document.activeElement?.textContent).toBe('claimant row');

        fireEvent.click(screen.getByRole('button', { name: /^co-owner: gone/i }));
        expect(document.activeElement?.textContent).toBe('co-owner row');
    });

    it.each([
        ['policy_number', 'Policy number', 'policy_number'],
        ['property.city', 'Property city', 'property.city'],
        ['property.latitude', 'Property', 'property.address'],
        [
            'insurance_company.insurance_company_name',
            'Insurance company name',
            'insurance_company_uuid',
        ],
        [
            'alliances.0.assignment_date',
            'Alliance 1 assignment date',
            'alliances.0.assignment_date',
        ],
        ['signers.0.customer.cell_phone', 'Co-owner mobile phone', 'co_owner'],
        ['cause_of_loss_uuids.0', 'Causes of loss', 'cause_of_loss_uuids'],
    ])('labels %s and points at its control', (path, label, control) => {
        expect(errorTarget(path, [SIGNER_ROLES[0]])).toEqual({ label, control });
    });
});

describe('claim screen', () => {
    it('names what is not recorded yet instead of inventing it', () => {
        render(
            <ClaimShow
                claim={DETAIL}
                canUpdate={false}
                canDelete={false}
                canRestore={false}
                canAssignPublicAdjuster={false}
            />,
        );

        expect(screen.getByRole('heading', { name: 'Claim #AQ-000123' })).toBeTruthy();
        expect(screen.getByRole('heading', { name: 'Claim progress' })).toBeTruthy();
        // No estimate permission: no estimate action at all.
        expect(screen.queryByRole('button', { name: /estimate/i })).toBeNull();
        expect(document.body.textContent).not.toContain('$');
    });

    it('shows the scope sheet front photo as the property, or the illustration', () => {
        const props = {
            claim: DETAIL,
            canUpdate: false,
            canDelete: false,
            canRestore: false,
            canAssignPublicAdjuster: false,
        };
        const view = render(<ClaimShow {...props} />);

        expect(document.querySelector('img[src="/img/house.webp"]')).toBeTruthy();

        view.rerender(
            <ClaimShow
                {...props}
                propertyPhotoUrl="/front.webp"
                scopeSheetPhotos={['/kitchen.webp', '/hall.webp']}
            />,
        );

        expect(screen.getByRole('img', { name: 'Front of the property' })).toHaveProperty(
            'src',
            expect.stringContaining('/front.webp'),
        );
        expect(screen.getByRole('img', { name: 'Damage 2' })).toBeTruthy();
    });

    it('generates an estimate only once the scope sheet is registered', () => {
        const props = {
            claim: DETAIL,
            canUpdate: false,
            canDelete: false,
            canRestore: false,
            canAssignPublicAdjuster: false,
            estimateCount: 0,
            canCreateEstimate: true,
        };
        const view = render(<ClaimShow {...props} />);
        const blocked = screen.getByRole('button', { name: 'Generate estimate' });

        expect(blocked).toHaveProperty('disabled', true);
        expect(screen.getByText('Register the scope sheet to generate the estimate.')).toBeTruthy();

        view.rerender(<ClaimShow {...props} estimateReady />);

        expect(screen.getByRole('button', { name: 'Generate estimate' }).getAttribute('href')).toBe(
            `/estimates/create?claim=${DETAIL.summary.uuid}`,
        );
    });

    it('generates an invoice only once an estimate is approved', () => {
        const props = {
            claim: DETAIL,
            canUpdate: false,
            canDelete: false,
            canRestore: false,
            canAssignPublicAdjuster: false,
            invoiceCount: 0,
            canCreateInvoice: true,
        };
        const view = render(<ClaimShow {...props} />);
        const blocked = screen.getByRole('button', { name: 'Generate invoice' });

        expect(blocked).toHaveProperty('disabled', true);
        expect(screen.getByText('Approve an estimate to generate the invoice.')).toBeTruthy();

        view.rerender(<ClaimShow {...props} invoiceReady />);

        expect(screen.getByRole('button', { name: 'Generate invoice' }).getAttribute('href')).toBe(
            `/invoices/create?claim=${DETAIL.summary.uuid}`,
        );
    });

    it('opens the one estimate, or the list when there are several', () => {
        const props = {
            claim: DETAIL,
            canUpdate: false,
            canDelete: false,
            canRestore: false,
            canAssignPublicAdjuster: false,
            latestEstimateUuid: 'estimate-1',
        };
        const view = render(<ClaimShow {...props} estimateCount={1} />);

        expect(screen.getByRole('button', { name: 'View estimate' }).getAttribute('href')).toBe(
            '/estimates/estimate-1',
        );

        view.rerender(<ClaimShow {...props} estimateCount={2} />);

        expect(
            screen.getByRole('button', { name: 'View estimates (2)' }).getAttribute('href'),
        ).toBe(`/estimates?filter[claim]=${DETAIL.summary.uuid}`);
    });

    it('keeps the focus on the claim when Restore takes its own button away', () => {
        render(
            <ClaimShow
                claim={DETAIL}
                canUpdate={false}
                canDelete={false}
                canRestore
                canAssignPublicAdjuster={false}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Restore claim' }));
        act(() => submitted.mock.calls[0]?.[2]?.onSuccess?.());

        expect(document.activeElement).toBe(
            screen.getByRole('heading', { name: 'Claim #AQ-000123' }),
        );
    });

    it('keeps the focus on the claim after it is deleted', async () => {
        const props = {
            claim: DETAIL,
            canUpdate: false,
            canRestore: false,
            canAssignPublicAdjuster: false,
        };
        const view = render(<ClaimShow {...props} canDelete />);

        fireEvent.click(screen.getByRole('button', { name: 'Delete claim' }));
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        // The server answers with a claim that can no longer be deleted.
        view.rerender(<ClaimShow {...props} canDelete={false} />);
        act(() => submitted.mock.calls[0]?.[2]?.onSuccess?.());

        await waitFor(() =>
            expect(document.activeElement).toBe(
                screen.getByRole('heading', { name: 'Claim #AQ-000123' }),
            ),
        );
    });

    it('lets a manager ask for the missing agreement', async () => {
        const { container } = render(
            <ClaimShow
                claim={DETAIL}
                canUpdate
                canDelete
                canRestore={false}
                canAssignPublicAdjuster
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Generate agreement' }));

        expect(submitted).toHaveBeenCalledWith('/claims/claim-1/agreement', {}, expect.anything());
        expect(await a11yViolations(container)).toEqual([]);
    });
});

describe('claim icons', () => {
    it('fills the glyphs of the theme and leaves the others outlined', () => {
        const { container } = render(
            <>
                <ClaimIcon icon={UserRound} />
                <ClaimIcon icon={Trash2} />
            </>,
        );
        const [solid, outline] = container.querySelectorAll('svg');

        expect(solid?.classList.contains('fill-current')).toBe(true);
        expect(outline?.classList.contains('fill-current')).toBe(false);
        expect(solid?.getAttribute('aria-hidden')).toBe('true');
    });
});

const INDEX_PROPS = {
    claims: { data: [], total: 0, current_page: 1, per_page: 15 },
    filters: {
        claimStatus: null,
        typeDamage: null,
        insuranceCompany: null,
        dateOfLossFrom: null,
        dateOfLossTo: null,
        createdFrom: null,
        createdTo: null,
        timezone: null,
        search: null,
        trashed: false,
        sort: '-created_at',
        page: 1,
        perPage: 15,
    },
    statusOptions: [{ value: 's-1', label: 'Open' }],
    damageTypeOptions: [{ value: 't-1', label: 'Water' }],
    insuranceCompanyOptions: [{ value: 'i-1', label: 'Acme Mutual' }],
    canCreate: false,
    canView: true,
    canUpdate: false,
    canDelete: false,
    canRestore: false,
    canBulkDelete: false,
    canBulkRestore: false,
    canExport: false,
};

const ONE_CLAIM = {
    data: [{ ...DETAIL.summary, date_of_loss: '2026-03-05' }],
    total: 1,
    current_page: 1,
    per_page: 15,
};

describe('claim list filters', () => {
    it('reads them from the page, so no permission to file claims is needed', () => {
        withQueries(<ClaimIndex {...INDEX_PROPS} />);

        expect(requestJson).not.toHaveBeenCalled();
    });

    it('filters by insurance company', async () => {
        withQueries(<ClaimIndex {...INDEX_PROPS} />);
        fireEvent.click(screen.getByRole('button', { name: /^filters/i }));

        expect((await screen.findAllByText('Insurance company')).length).toBeGreaterThan(0);
    });

    it('offers a retry on the edit form when a list fails', async () => {
        requestJson.mockRejectedValue(new Error('down'));
        withQueries(<ClaimEditForm claim={DETAIL} canAssign={false} />);

        expect(await screen.findByText('Some lists could not be loaded.')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Try again' })).toBeTruthy();
    });
});

describe('claim documents', () => {
    const manager = {
        claim: DETAIL,
        canUpdate: false,
        canDelete: false,
        canRestore: false,
        canAssignPublicAdjuster: true,
    };
    const ready = { ...DETAIL, agreement_ready: true };

    const askForAgreement = (): void => {
        fireEvent.click(screen.getByRole('button', { name: 'Generate agreement' }));
        act(() => submitted.mock.calls[0]?.[2]?.onSuccess?.());
    };

    it('asks again until the requested agreement is there', () => {
        const view = render(<ClaimShow {...manager} />);
        expect(poll.start).not.toHaveBeenCalled();

        askForAgreement();

        expect(poll.start).toHaveBeenCalledTimes(1);
        expect(screen.getByText(/this page updates by itself/i)).toBeTruthy();

        view.rerender(<ClaimShow {...manager} claim={ready} />);

        expect(poll.stop).toHaveBeenCalled();
        expect(screen.getByText('Your document is ready.')).toBeTruthy();
    });

    it('stops asking after two minutes and says so', () => {
        vi.useFakeTimers();
        render(<ClaimShow {...manager} />);

        askForAgreement();
        act(() => void vi.advanceTimersByTime(120_000));

        expect(poll.stop).toHaveBeenCalled();
        expect(screen.getByText(/still not ready/i)).toBeTruthy();
    });

    it('says why a download failed', async () => {
        requestJson.mockRejectedValue(new HttpRequestError('Too Many Attempts.', 429));
        render(<ClaimShow {...manager} claim={ready} />);

        fireEvent.click(screen.getByRole('button', { name: 'Download agreement' }));

        expect(await screen.findByText(/too many attempts\. wait a minute/i)).toBeTruthy();
    });

    it('drops a download when the person leaves the page', () => {
        let signal: AbortSignal | undefined;
        requestJson.mockImplementation((_path, options) => {
            signal = options?.signal;

            return new Promise(() => undefined);
        });
        const view = render(<ClaimShow {...manager} claim={ready} />);

        fireEvent.click(screen.getByRole('button', { name: 'Download agreement' }));
        view.unmount();

        expect(signal?.aborted).toBe(true);
    });
});

describe('claim dates and phones', () => {
    it('writes the loss date on the list as the claim page does', () => {
        withQueries(<ClaimIndex {...INDEX_PROPS} claims={ONE_CLAIM} />);

        expect(screen.getByText('Mar 5, 2026')).toBeTruthy();
    });

    it('formats the dates and the phone on the review', () => {
        const data: ClaimFormValues = {
            ...filled(),
            claimant: {
                uuid: '',
                draft: { ...NEW_PERSON, cell_phone: '7135550142' },
                label: 'Maria Lopez',
            },
            date_of_loss: '2026-03-05',
        };
        render(
            <ReviewStep
                form={{
                    data,
                    errorFor: () => undefined,
                    setField: () => undefined,
                    clearErrors: () => undefined,
                    disabled: false,
                }}
                catalogs={{ statuses: [], damageTypes: [], causes: [], alliances: [] }}
                onEdit={() => undefined}
            />,
        );

        expect(screen.getByText('Mar 5, 2026')).toBeTruthy();
        expect(screen.getByText(/\(713\) 555-0142/)).toBeTruthy();
    });

    it('does not offer a loss date in the future', () => {
        withQueries(<ClaimEditForm claim={DETAIL} canAssign={false} />);

        expect(field('date_of_loss').max).toBe(new Date().toLocaleDateString('en-CA'));
    });
});

describe('claim pages', () => {
    it('lists claims accessibly and asks before deleting one', async () => {
        const { container } = withQueries(
            <ClaimIndex {...INDEX_PROPS} claims={ONE_CLAIM} canDelete />,
        );
        expect(await a11yViolations(container)).toEqual([]);

        fireEvent.click(screen.getByRole('button', { name: 'Actions for claim AQ-000123' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));
        expect(submitted).not.toHaveBeenCalled();
        fireEvent.click(await screen.findByRole('button', { name: 'Delete' }));

        expect(submitted).toHaveBeenCalledWith('/claims/claim-1', undefined, expect.anything());
    }, 15_000);

    it('edits a claim accessibly and saves it to its own address', async () => {
        formState.isDirty = true;
        const { container } = withQueries(<ClaimEditForm claim={DETAIL} canAssign={false} />);
        expect(await a11yViolations(container)).toEqual([]);

        fireEvent.click(screen.getByRole('button', { name: /save changes/i }));

        expect(submitted).toHaveBeenCalledWith(
            '/claims/claim-1',
            expect.anything(),
            expect.anything(),
        );
    }, 15_000);

    it('does not save an edit that leaves a required field empty', () => {
        formState.isDirty = true;
        withQueries(<ClaimEditForm claim={DETAIL} canAssign={false} />);
        fireEvent.change(field('policy_number'), { target: { value: '' } });
        fireEvent.click(screen.getByRole('button', { name: /save changes/i }));

        expect(errorSummary()).toBeTruthy();
        expect(submitted).not.toHaveBeenCalled();
    });

    it('files the claim, and opens the step the server refuses', async () => {
        answerCatalogs();
        withQueries(<ClaimWizard canAssign={false} />);
        await reachReview();

        fireEvent.click(screen.getByRole('button', { name: /create claim/i }));
        expect(submitted).toHaveBeenCalledWith('/claims', expect.anything(), expect.anything());
        act(() => submitted.mock.calls[0]?.[2]?.onError?.({ policy_number: 'Taken.' }));

        const steps = within(screen.getByRole('navigation', { name: 'Claim steps' }));
        expect(steps.getByRole('button', { current: 'step' }).textContent).toContain(
            'Claim details',
        );
    }, 15_000);
});
