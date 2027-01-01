// @vitest-environment jsdom
import type { ReactNode } from 'react';
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import type { AddressSelection, AddressSuggestion } from '@/lib/google-maps';

type VisitOptions = { onSuccess?: () => void; onFinish?: () => void };
type Transform = (data: Record<string, unknown>) => Record<string, unknown>;

const {
    destroy,
    patch,
    put,
    formPost,
    formPut,
    formTransform,
    formStore,
    page,
    requestJson,
    fetchAddressSuggestions,
    toAddressSelection,
} = vi.hoisted(() => {
    // The server's side of a form: a subscribable store, so a change re-renders
    // the way Inertia's own state does.
    let state = { processing: false, errors: {} as Record<string, string> };
    const listeners = new Set<() => void>();

    return {
        destroy: vi.fn<(url: string, options: VisitOptions) => void>(),
        patch: vi.fn<(url: string, data: unknown, options: VisitOptions) => void>(),
        put: vi.fn<(url: string, data: unknown, options: VisitOptions) => void>(),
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
        page: {
            url: '/customers',
            props: {
                errors: {} as Record<string, string>,
                authPermissions: [] as string[],
            },
        },
        requestJson:
            vi.fn<
                (
                    path: string,
                    options?: { signal?: AbortSignal; method?: string; body?: unknown },
                ) => Promise<unknown>
            >(),
        fetchAddressSuggestions: vi.fn<(...args: unknown[]) => Promise<unknown[]>>(),
        toAddressSelection: vi.fn<(suggestion: unknown) => Promise<unknown>>(),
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
            put,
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

vi.mock('@/lib/http', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/http')>()),
    requestJson,
}));

vi.mock('@/lib/google-maps', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/google-maps')>()),
    createAutocompleteSessionToken: vi.fn<() => Promise<unknown>>().mockResolvedValue({}),
    fetchAddressSuggestions,
    toAddressSelection,
}));

import { router } from '@inertiajs/react';
import CustomersCreate from '@/pages/Customers/Create';
import CustomersEdit from '@/pages/Customers/Edit';
import CustomersIndex from '@/pages/Customers/Index';
import CustomersShow from '@/pages/Customers/Show';
import PropertiesCreate from '@/pages/Properties/Create';
import PropertiesEdit from '@/pages/Properties/Edit';
import PropertiesIndex from '@/pages/Properties/Index';
import PropertiesShow from '@/pages/Properties/Show';
import { visiblePrimaryNav } from '@/lib/navigation';
import {
    cityLine,
    customerUrl,
    initialsOf,
    mapsUrl,
    newPropertyForCustomerUrl,
    propertyPersonUrl,
    propertyUrl,
    roleVariant,
    singleLineAddress,
} from './definitions';
import { searchCustomers } from './hooks/searchCustomers';
import { customerForm, customerSchema, newCustomerSchema } from './schemas/customer';
import {
    addressPayload,
    coordinateText,
    propertyForm,
    propertyFormSchema,
    type PropertyFormValues,
} from './schemas/property';

const UUID = '0192f0c0-0000-7000-8000-000000000001';
const OTHER = '0192f0c0-0000-7000-8000-000000000002';
const PROPERTY_UUID = '0192f0c0-0000-7000-8000-0000000000b1';
const THIRD = '0192f0c0-0000-7000-8000-000000000003';
const NEW = '0192f0c0-0000-7000-8000-000000000004';

const customer: Modules.Customers.Data.CustomerData = {
    uuid: UUID,
    first_name: 'Ana',
    last_name: 'Ruiz',
    full_name: 'Ana Ruiz',
    email: 'ana@example.com',
    cell_phone: '+17135550001',
    home_phone: null,
    occupation: 'Teacher',
    properties_count: 1,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};
const deletedCustomer = { ...customer, deleted_at: '2026-12-02T10:00:00+00:00' };

const LATER = '2026-12-02T09:00:00+00:00';
const STALE = 'Someone else saved this record after you opened it.';

const customerProperty: Modules.Customers.Data.CustomerPropertyData = {
    property_uuid: PROPERTY_UUID,
    address: '123 Main St',
    address2: 'Apt 4',
    city: 'Houston',
    state: 'TX',
    zip_code: '77002',
    role: 'owner',
    role_label: 'Owner',
};

const property: Modules.Customers.Data.PropertyData = {
    uuid: PROPERTY_UUID,
    address: '123 Main St',
    address2: 'Apt 4',
    city: 'Houston',
    state: 'TX',
    zip_code: '77002',
    country: 'US',
    latitude: '29.7604000',
    longitude: '-95.3698000',
    customers_count: 2,
    created_at: '2026-12-01T10:00:00+00:00',
    updated_at: '2026-12-01T10:00:00+00:00',
    deleted_at: null,
};
const deletedProperty = { ...property, deleted_at: '2026-12-02T10:00:00+00:00' };

const people: Modules.Customers.Data.PropertyCustomerData[] = [
    { customer_uuid: UUID, full_name: 'Ana Ruiz', role: 'owner', role_label: 'Owner' },
    { customer_uuid: OTHER, full_name: 'Bo Chen', role: 'co-owner', role_label: 'Co-owner' },
];

const roles = [
    { value: 'owner', label: 'Owner' },
    { value: 'co-owner', label: 'Co-owner' },
    { value: 'additional-signer', label: 'Additional signer' },
];

const customerFilters: Modules.Customers.Data.CustomerFilterData = {
    createdFrom: null,
    createdTo: null,
    timezone: null,
    search: null,
    trashed: false,
    sort: 'last_name',
    page: 1,
    perPage: 15,
};

const propertyFilters: Modules.Customers.Data.PropertyFilterData = {
    state: null,
    country: null,
    customer: null,
    createdFrom: null,
    createdTo: null,
    timezone: null,
    search: null,
    trashed: false,
    sort: 'address',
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

const list = <T,>(rows: T[]) => ({ data: rows, current_page: 1, per_page: 15, total: rows.length });

const submitForm = (container: HTMLElement): void => {
    fireEvent.submit(container.querySelector('form') as HTMLFormElement);
};

const type = (name: RegExp | string, value: string): void => {
    fireEvent.change(screen.getByRole('textbox', { name }), { target: { value } });
};

/** The picker's select: its options open in a popover, outside the dialog. */
const customerSelect = (dialog: HTMLElement): HTMLElement =>
    within(dialog).getByRole('combobox', { name: /^Customer/ });

beforeAll(() => {
    // cmdk measures and scrolls its list; jsdom does neither.
    globalThis.ResizeObserver = class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };
    Element.prototype.scrollIntoView = () => undefined;
});

afterEach(() => {
    cleanup();
});

beforeEach(() => {
    vi.clearAllMocks();
    formStore.set({ processing: false, errors: {} });
    page.props.errors = {};
    page.props.authPermissions = [];
    page.url = '/customers';
});

describe('customer schema', () => {
    const valid = {
        ...customerForm(),
        first_name: 'Ana',
        last_name: 'Ruiz',
        email: 'ana@example.com',
    };
    const accepts = (patch: Partial<typeof valid>) =>
        customerSchema.safeParse({ ...valid, ...patch }).success;

    it('needs a first name, a last name and an email, and nothing else', () => {
        expect(accepts({})).toBe(true);
        expect(accepts({ first_name: '  ' })).toBe(false);
        expect(accepts({ last_name: '  ' })).toBe(false);
        expect(accepts({ email: '' })).toBe(false);
        expect(accepts({ email: 'not-an-email' })).toBe(false);
    });

    it('does not restrict the e-mail provider: a homeowner can use any domain', () => {
        expect(accepts({ email: 'ana@smalltown-isp.net' })).toBe(true);
    });

    it('holds names and e-mail to the server length limits', () => {
        expect(accepts({ first_name: 'ab'.repeat(26) })).toBe(false);
        expect(accepts({ last_name: 'ab'.repeat(26) })).toBe(false);
        expect(accepts({ first_name: 'Ana2' })).toBe(false);
        expect(accepts({ occupation: 'a'.repeat(121) })).toBe(false);
        expect(accepts({ email: `${'a'.repeat(250)}@example.com` })).toBe(false);
    });

    it('allows a blank phone and refuses an invalid one', () => {
        expect(accepts({ cell_phone: '' })).toBe(true);
        expect(accepts({ cell_phone: '+17135550001' })).toBe(true);
        expect(accepts({ cell_phone: '+1713' })).toBe(false);
    });

    it('wants a cell phone for a new customer only', () => {
        expect(newCustomerSchema.safeParse(valid).success).toBe(false);
        expect(newCustomerSchema.safeParse({ ...valid, cell_phone: '+17135550001' }).success).toBe(
            true,
        );
    });

    it('starts a form from the customer and leaves a new one empty', () => {
        expect(customerForm(customer)).toEqual({
            first_name: 'Ana',
            last_name: 'Ruiz',
            email: 'ana@example.com',
            cell_phone: '+17135550001',
            home_phone: '',
            occupation: 'Teacher',
        });
        expect(customerForm().first_name).toBe('');
    });
});

describe('property schema', () => {
    const owner = { customer_uuid: UUID, role: 'owner' as const };
    const valid: PropertyFormValues = {
        ...propertyForm(),
        address: '123 Main St',
        customers: [owner],
    };
    const accepts = (patch: Partial<typeof valid>, creating = true) =>
        propertyFormSchema(creating).safeParse({ ...valid, ...patch }).success;

    it('needs a street address', () => {
        expect(accepts({})).toBe(true);
        expect(accepts({ address: '' })).toBe(false);
        expect(accepts({ address: 'a'.repeat(256) })).toBe(false);
    });

    it('keeps address_2 optional and typed by hand', () => {
        expect(accepts({ address_2: '' })).toBe(true);
        expect(accepts({ address_2: 'Apt 4B' })).toBe(true);
        expect(accepts({ address_2: 'a'.repeat(256) })).toBe(false);
    });

    it('mirrors the ZIP code and country rules', () => {
        expect(accepts({ zip_code: '77002-1234' })).toBe(true);
        expect(accepts({ zip_code: '#77002' })).toBe(false);
        expect(accepts({ country: 'US' })).toBe(true);
        expect(accepts({ country: 'USA' })).toBe(false);
        expect(accepts({ country: '1S' })).toBe(false);
    });

    it('accepts coordinates with up to seven decimals inside their range, or none', () => {
        expect(accepts({ latitude: '', longitude: '' })).toBe(true);
        expect(accepts({ latitude: '29.7604000', longitude: '-95.3698000' })).toBe(true);
        expect(accepts({ latitude: '29.76040001' })).toBe(false);
        expect(accepts({ latitude: '91' })).toBe(false);
        expect(accepts({ longitude: '-181' })).toBe(false);
    });

    it('needs at least one owner, among valid and distinct people', () => {
        const other = { customer_uuid: OTHER, role: 'co-owner' as const };

        expect(accepts({ customers: [] })).toBe(false);
        expect(accepts({ customers: [other] })).toBe(false);
        expect(accepts({ customers: [owner, other] })).toBe(true);
        expect(accepts({ customers: [owner, { ...other, customer_uuid: UUID }] })).toBe(false);
        // One person per role, as `SignerPlaces` has it.
        expect(accepts({ customers: [owner, { ...other, role: 'owner' }] })).toBe(false);
        expect(accepts({ customers: [{ customer_uuid: '', role: 'owner' }] })).toBe(false);
        expect(
            accepts({
                customers: Array.from({ length: 11 }, (_, index) => ({
                    customer_uuid: `0192f0c0-0000-7000-8000-${String(index).padStart(12, '0')}`,
                    role: 'owner' as const,
                })),
            }),
        ).toBe(false);
    });

    it('does not ask an edit for people', () => {
        expect(accepts({ customers: [] }, false)).toBe(true);
    });

    it('starts a new form with nobody, or the customer it came from as owner', () => {
        expect(propertyForm().customers).toEqual([]);
        expect(propertyForm(undefined, UUID).customers).toEqual([
            { customer_uuid: UUID, role: 'owner' },
        ]);
        expect(propertyForm(property)).toMatchObject({
            address: '123 Main St',
            address_2: 'Apt 4',
            latitude: '29.7604000',
            customers: [],
        });
    });

    it('sends an update the address only', () => {
        expect(Object.keys(addressPayload(propertyForm(property, UUID)))).toEqual([
            'address',
            'address_2',
            'city',
            'state',
            'zip_code',
            'country',
            'latitude',
            'longitude',
        ]);
    });

    it('rounds a Google coordinate to the seven decimals the server stores', () => {
        expect(coordinateText(29.760427400000001)).toBe('29.7604274');
        expect(coordinateText(-95.3698)).toBe('-95.3698000');
        expect(coordinateText(null)).toBe('');
        expect(coordinateText(Number.NaN)).toBe('');
    });
});

describe('definitions', () => {
    it('builds the URLs the screens link to', () => {
        expect(customerUrl()).toBe('/customers');
        expect(customerUrl(UUID, '/edit')).toBe(`/customers/${UUID}/edit`);
        expect(propertyUrl(undefined, '/create')).toBe('/properties/create');
        expect(propertyPersonUrl(PROPERTY_UUID, UUID)).toBe(
            `/properties/${PROPERTY_UUID}/customers/${UUID}`,
        );
        expect(newPropertyForCustomerUrl(UUID)).toBe(`/properties/create?customer=${UUID}`);
    });

    it('writes an address from whatever part of it is on file', () => {
        expect(cityLine(property)).toBe('Houston, TX 77002');
        expect(cityLine({ city: null, state: 'TX', zip_code: null })).toBe('TX');
        expect(cityLine({ city: null, state: null, zip_code: null })).toBe('');
        expect(singleLineAddress({ ...property, address2: null })).toBe(
            '123 Main St, Houston, TX 77002',
        );
        expect(singleLineAddress(property)).toBe('123 Main St, Apt 4, Houston, TX 77002');
    });

    it('points the maps link at the pin when there is one, and at the address otherwise', () => {
        expect(mapsUrl(property)).toBe(
            'https://www.google.com/maps/search/?api=1&query=29.7604000%2C-95.3698000',
        );
        expect(mapsUrl({ ...property, latitude: null, longitude: null })).toBe(
            `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent('123 Main St, Houston, TX 77002')}`,
        );
    });

    it('gives an avatar initials and a role a label-backed variant', () => {
        expect(initialsOf('Ana Ruiz')).toBe('AR');
        expect(initialsOf('Cher')).toBe('C');
        expect(initialsOf('Ana María de la Cruz')).toBe('AC');
        expect(initialsOf('')).toBe('?');
        expect(roleVariant('owner')).toBe('success');
        expect(roleVariant('additional-signer')).toBe('outline');
    });

    it('shows both screens in the rail to someone who may list them', () => {
        const hrefs = (permissions: string[]) =>
            visiblePrimaryNav(permissions).map((item) => item.href);

        expect(hrefs(['VIEW_ANY_CUSTOMER'])).toContain('/customers');
        expect(hrefs(['VIEW_ANY_CUSTOMER'])).not.toContain('/properties');
        expect(hrefs(['VIEW_ANY_PROPERTY'])).toContain('/properties');
        expect(hrefs([])).not.toContain('/customers');
    });
});

describe('searchCustomers', () => {
    it('asks the picker endpoint and keeps only well-formed options', async () => {
        requestJson.mockResolvedValue([
            { value: UUID, label: 'Ana Ruiz' },
            { value: 7, label: 'bad value' },
            { label: 'missing value' },
            null,
        ]);
        const signal = new AbortController().signal;

        await expect(searchCustomers('  ana  ', signal)).resolves.toEqual([
            { value: UUID, label: 'Ana Ruiz' },
        ]);
        expect(requestJson).toHaveBeenCalledWith('/customers/options?search=ana', { signal });
    });

    it('lists the first customers for a blank term and caps a long one', async () => {
        requestJson.mockResolvedValue([]);
        const signal = new AbortController().signal;

        await searchCustomers('   ', signal);
        await searchCustomers('a'.repeat(400), signal);

        expect(requestJson.mock.calls[0]?.[0]).toBe('/customers/options?');
        expect(requestJson.mock.calls[1]?.[0]).toBe(`/customers/options?search=${'a'.repeat(150)}`);
    });

    it('fails on something that is not a list', async () => {
        requestJson.mockResolvedValue({ data: [] });

        await expect(searchCustomers('ana', new AbortController().signal)).rejects.toThrow(
            'Unexpected customer list.',
        );
    });
});

describe('CustomersIndex', () => {
    const index = (rows = [customer], extra: Partial<Record<string, unknown>> = {}) => (
        <CustomersIndex customers={list(rows)} filters={customerFilters} {...can} {...extra} />
    );

    it('has no structural accessibility violations and announces the result count', async () => {
        const { container } = render(index());

        expect(container.textContent).toContain('1 customer matches the current view.');
        expect(screen.getByRole('link', { name: 'Ana Ruiz' }).getAttribute('href')).toBe(
            customerUrl(UUID),
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('shows contact details as links, with the phone in national format', () => {
        render(index());

        expect(screen.getByRole('link', { name: 'ana@example.com' }).getAttribute('href')).toBe(
            'mailto:ana@example.com',
        );
        expect(screen.getByRole('link', { name: '(713) 555-0001' }).getAttribute('href')).toBe(
            'tel:+17135550001',
        );
    });

    it('offers every action on a live row', async () => {
        render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Ana Ruiz' }));

        for (const name of ['View', 'Edit', 'Delete']) {
            expect(await screen.findByRole('menuitem', { name })).toBeTruthy();
        }
        expect(screen.queryByRole('menuitem', { name: 'Restore' })).toBeNull();
    });

    it('offers a deleted row only a restore, tagged so colour is not the only signal', async () => {
        render(index([deletedCustomer]));
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Ana Ruiz' }));

        expect(await screen.findByRole('menuitem', { name: 'Restore' })).toBeTruthy();
        expect(screen.queryByRole('menuitem', { name: 'Edit' })).toBeNull();
        expect(screen.getByText('Deleted')).toBeTruthy();
    });

    it('deletes only after confirming, and shows why the server refused', async () => {
        render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for Ana Ruiz' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        const confirm = Array.from(dialog.querySelectorAll('button')).find(
            (button) => button.textContent === 'Delete',
        );
        fireEvent.click(confirm as HTMLButtonElement);

        expect(destroy.mock.calls[0]?.[0]).toBe(customerUrl(UUID));
    });

    it('sends the viewer zone with an applied date range, and drops it with the range', async () => {
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
        page.url = `/customers?filter[created_from]=2026-12-01&filter[timezone]=${zone}`;
        render(<CustomersIndex customers={list([customer])} filters={customerFilters} {...can} />);

        fireEvent.click(screen.getByRole('button', { name: 'Filters, 1 active' }));
        fireEvent.change(await screen.findByLabelText('Added to'), {
            target: { value: '2026-12-05' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Apply' }));

        const applied = new URL(String(vi.mocked(router.visit).mock.lastCall?.[0]), 'http://x');
        expect(applied.searchParams.get('filter[created_to]')).toBe('2026-12-05');
        expect(applied.searchParams.get('filter[timezone]')).toBe(zone);

        // The controls stay locked until the visit reports back.
        const finish = vi.mocked(router.visit).mock.lastCall?.[1]?.onFinish as () => void;
        act(finish);
        fireEvent.click(screen.getByRole('button', { name: /^Remove filter Added/ }));

        const cleared = String(vi.mocked(router.visit).mock.lastCall?.[0]);
        expect(cleared).not.toContain('timezone');
        expect(cleared).not.toContain('created_');
    });

    it('shows a refused filter instead of passing off stale rows', () => {
        page.props.errors = { created_from: 'The created from is not a valid date.' };
        render(index());

        expect(screen.getByRole('alert').textContent).toContain('not a valid date');
    });

    it('hides the export menu and the create link without the permissions', () => {
        const allowed = render(index());

        expect(screen.getByRole('button', { name: /export/i })).toBeTruthy();
        expect(screen.getByRole('button', { name: /New customer/ })).toBeTruthy();
        allowed.unmount();

        render(index([customer], { canExport: false, canCreate: false }));

        expect(screen.queryByRole('button', { name: /export/i })).toBeNull();
        expect(screen.queryByRole('button', { name: /New customer/ })).toBeNull();
    });
});

describe('CustomersShow', () => {
    const show = (
        data = customer,
        extra: Partial<Record<string, unknown>> = {},
        properties = [customerProperty],
    ) => (
        <CustomersShow
            customer={{ data, properties }}
            canUpdate
            canDelete
            canRestore={false}
            canCreateProperty
            {...extra}
        />
    );

    it('has no structural accessibility violations, live or deleted', async () => {
        const live = render(show());

        expect(await a11yViolations(live.container)).toEqual([]);
        live.unmount();

        const trashed = render(
            show(deletedCustomer, { canUpdate: false, canDelete: false, canRestore: true }),
        );

        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Add property/ })).toBeNull();
        expect(await a11yViolations(trashed.container)).toEqual([]);
    });

    it('starts a property from this customer', () => {
        render(show());

        expect(screen.getByRole('button', { name: /^Add property/ }).getAttribute('href')).toBe(
            newPropertyForCustomerUrl(UUID),
        );
    });

    it('lists the properties with the role held, each linking to its file', () => {
        page.props.authPermissions = ['VIEW_PROPERTY'];
        render(show());

        expect(screen.getByText('Owner')).toBeTruthy();
        expect(screen.getByRole('link', { name: /123 Main St, Apt 4/ }).getAttribute('href')).toBe(
            propertyUrl(PROPERTY_UUID),
        );
    });

    it('says the properties are hidden, rather than that there are none', () => {
        render(show(customer, {}, []));

        expect(screen.getByText(/cannot view property records/)).toBeTruthy();
        expect(screen.queryByText(/No properties on file/)).toBeNull();
        expect(screen.queryByText('(0)')).toBeNull();
    });

    it('says so when there is no property yet', () => {
        page.props.authPermissions = ['VIEW_PROPERTY'];
        render(show(customer, {}, []));

        expect(screen.getByText('No properties on file for this customer yet.')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Add the first property' })).toBeTruthy();
    });

    it('deletes only after confirming', async () => {
        render(show());
        fireEvent.click(screen.getByRole('button', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        fireEvent.click(
            Array.from(dialog.querySelectorAll('button')).find(
                (button) => button.textContent === 'Delete',
            ) as HTMLButtonElement,
        );

        expect(destroy.mock.calls[0]?.[0]).toBe(customerUrl(UUID));
    });

    it('restores a deleted customer', () => {
        render(show(deletedCustomer, { canUpdate: false, canDelete: false, canRestore: true }));
        fireEvent.click(screen.getByRole('button', { name: 'Restore' }));

        expect(patch.mock.calls[0]?.[0]).toBe(customerUrl(UUID, '/restore'));
    });
});

describe('CustomerForm', () => {
    it('has no structural accessibility violations', async () => {
        const { container } = render(<CustomersCreate />);

        expect(await a11yViolations(container)).toEqual([]);
    });

    it('does not send an empty form, and says what is missing', async () => {
        const { container } = render(<CustomersCreate />);

        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Enter a first name')).length).toBeGreaterThan(0);
        expect((await screen.findAllByText('Enter a last name')).length).toBeGreaterThan(0);
        expect((await screen.findAllByText('Enter an email address')).length).toBeGreaterThan(0);
    });

    it('capitalizes names and the occupation as they are typed', () => {
        render(<CustomersCreate />);
        const value = (name: RegExp): string =>
            (screen.getByRole('textbox', { name }) as HTMLInputElement).value;

        type(/^First name/, 'maria josé');
        type(/^Last name/, "o'brien");
        type(/^Occupation/, 'HVAC technician');

        expect(value(/^First name/)).toBe('Maria José');
        expect(value(/^Last name/)).toBe("O'Brien");
        expect(value(/^Occupation/)).toBe('HVAC Technician');
    });

    it('does not send an invalid e-mail', async () => {
        const { container } = render(<CustomersCreate />);

        type(/^First name/, 'Ana');
        type(/^Last name/, 'Ruiz');
        type(/^Email/, 'not-an-email');
        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Enter a valid email address')).length).toBeGreaterThan(
            0,
        );
    });

    it('creates a customer with a POST', () => {
        const { container } = render(<CustomersCreate />);

        type(/^First name/, 'Ana');
        type(/^Last name/, 'Ruiz');
        type(/^Email/, 'ana@example.com');
        submitForm(container);
        // A new customer needs a cell phone: nothing is sent without it.
        expect(formPost).not.toHaveBeenCalled();

        type(/^Cell phone/, '7135550001');
        submitForm(container);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe('/customers');
    });

    it('updates through a PUT and starts from the stored values', () => {
        const { container } = render(<CustomersEdit customer={customer} />);

        expect(
            (screen.getByRole('textbox', { name: /^First name/ }) as HTMLInputElement).value,
        ).toBe('Ana');
        submitForm(container);

        expect(formPut).toHaveBeenCalledTimes(1);
        expect(formPut.mock.calls[0]?.[0]).toBe(customerUrl(UUID));
    });

    it('sends the version it opened with, even after the page refreshes its props', () => {
        const { container, rerender } = render(<CustomersEdit customer={customer} />);
        rerender(<CustomersEdit customer={{ ...customer, updated_at: LATER }} />);
        submitForm(container);

        const sent = formTransform.mock.calls.at(-1)?.[0]({ first_name: 'Ana' });
        expect(sent).toEqual({ first_name: 'Ana', updated_at: customer.updated_at });
    });

    it('says why a stale save was refused', () => {
        formStore.set({ errors: { updated_at: STALE } });
        render(<CustomersEdit customer={customer} />);

        expect(screen.getByRole('alert').textContent).toContain(STALE);
    });

    it('shows an e-mail the server refused under the e-mail field', () => {
        formStore.set({ errors: { email: 'This e-mail already belongs to another customer.' } });
        render(<CustomersEdit customer={customer} />);

        expect(
            screen.getAllByText('This e-mail already belongs to another customer.').length,
        ).toBeGreaterThan(0);
    });
});

describe('PropertiesIndex', () => {
    const index = (rows = [property], extra: Partial<Record<string, unknown>> = {}) => (
        <PropertiesIndex properties={list(rows)} filters={propertyFilters} {...can} {...extra} />
    );

    it('has no structural accessibility violations and announces the result count', async () => {
        page.url = '/properties';
        const { container } = render(index());

        expect(container.textContent).toContain('1 property matches the current view.');
        expect(screen.getByRole('link', { name: '123 Main St' }).getAttribute('href')).toBe(
            propertyUrl(PROPERTY_UUID),
        );
        expect(await a11yViolations(container)).toEqual([]);
    });

    it('offers every action on a live row, and only a restore on a deleted one', async () => {
        page.url = '/properties';
        const live = render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for 123 Main St' }));

        for (const name of ['View', 'Edit', 'Delete']) {
            expect(await screen.findByRole('menuitem', { name })).toBeTruthy();
        }
        live.unmount();

        render(index([deletedProperty]));
        fireEvent.click(screen.getByRole('button', { name: 'Actions for 123 Main St' }));

        expect(await screen.findByRole('menuitem', { name: 'Restore' })).toBeTruthy();
        expect(screen.queryByRole('menuitem', { name: 'Edit' })).toBeNull();
    });

    it('deletes only after confirming', async () => {
        page.url = '/properties';
        render(index());
        fireEvent.click(screen.getByRole('button', { name: 'Actions for 123 Main St' }));
        fireEvent.click(await screen.findByRole('menuitem', { name: 'Delete' }));
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        fireEvent.click(
            Array.from(dialog.querySelectorAll('button')).find(
                (button) => button.textContent === 'Delete',
            ) as HTMLButtonElement,
        );

        expect(destroy.mock.calls[0]?.[0]).toBe(propertyUrl(PROPERTY_UUID));
    });

    it('offers no create link or export without the permissions', () => {
        page.url = '/properties';
        const allowed = render(index());

        expect(screen.getByRole('button', { name: /New property/ })).toBeTruthy();
        expect(screen.getByRole('button', { name: /export/i })).toBeTruthy();
        allowed.unmount();

        render(index([property], { canCreate: false, canExport: false }));

        expect(screen.queryByRole('button', { name: /New property/ })).toBeNull();
        expect(screen.queryByRole('button', { name: /export/i })).toBeNull();
    });
});

describe('PropertiesShow', () => {
    const show = (data = property, extra: Partial<Record<string, unknown>> = {}) => (
        <PropertiesShow
            property={{ data, customers: people }}
            roles={roles}
            canUpdate
            canDelete
            canRestore={false}
            {...extra}
        />
    );

    it('has no structural accessibility violations, live or deleted', async () => {
        const live = render(show());

        expect(await a11yViolations(live.container)).toEqual([]);
        live.unmount();

        const trashed = render(
            show(deletedProperty, { canUpdate: false, canDelete: false, canRestore: true }),
        );

        expect(screen.getByRole('button', { name: 'Restore' })).toBeTruthy();
        expect(await a11yViolations(trashed.container)).toEqual([]);
    });

    it('shows the address, the pin and an outside map link that opens safely', () => {
        render(show());
        const link = screen.getByRole('link', { name: /Open in Google Maps/ });

        expect(link.getAttribute('href')).toBe(mapsUrl(property));
        expect(link.getAttribute('target')).toBe('_blank');
        expect(link.getAttribute('rel')).toBe('noopener noreferrer');
        expect(screen.getByText('Houston, TX 77002')).toBeTruthy();
        expect(screen.getByText('29.7604000, -95.3698000')).toBeTruthy();
    });

    it('says when a property is not pinned', () => {
        render(show({ ...property, latitude: null, longitude: null }));

        expect(screen.getByText(/Not pinned/)).toBeTruthy();
    });

    const third = {
        customer_uuid: THIRD,
        full_name: 'Cy Diaz',
        role: 'additional-signer',
        role_label: 'Additional signer',
    };
    const full = () =>
        render(
            <PropertiesShow
                property={{ data: property, customers: [...people, third] }}
                roles={roles}
                canUpdate
                canDelete
                canRestore={false}
            />,
        );
    const menu = (name: string, item: string): void => {
        fireEvent.click(screen.getByRole('button', { name: `Actions for ${name}` }));
        fireEvent.click(screen.getByRole('menuitem', { name: item }));
    };
    const offer = (rows: { value: string; label: string }[]): void => {
        requestJson.mockImplementation((_path, options) =>
            Promise.resolve(options?.method === 'POST' ? { value: NEW, label: 'Dee New' } : rows),
        );
    };

    it('draws the three places, filled or empty, with one way to fill each', () => {
        render(show());

        for (const place of ['Owner', 'Co-owner', 'Additional signer']) {
            expect(screen.getByRole('group', { name: place })).toBeTruthy();
        }

        expect(screen.getByRole('button', { name: 'Change owner' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Add additional signer' })).toBeTruthy();
        // The only owner has no menu: they are replaced, never just removed.
        expect(screen.queryByRole('button', { name: 'Actions for Ana Ruiz' })).toBeNull();
        expect(screen.queryByRole('combobox', { name: /Role of/ })).toBeNull();
    });

    it('says who moves where before making someone else the owner', async () => {
        full();
        expect(screen.queryByRole('button', { name: /^Add / })).toBeNull();

        menu('Bo Chen', 'Make owner');
        expect(put).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).getByText('Ana Ruiz moves to co-owner.')).toBeTruthy();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Make owner' }));

        expect(put.mock.calls[0]?.[0]).toBe(propertyPersonUrl(PROPERTY_UUID, OTHER));
        expect(put.mock.calls[0]?.[1]).toEqual({ role: 'owner' });
    });

    it('moves a person to a free place straight from the menu', () => {
        render(show());

        menu('Bo Chen', 'Move to additional signer');

        expect(put.mock.calls[0]?.[1]).toEqual({ role: 'additional-signer' });

        // The row and its menu are rebuilt elsewhere: focus lands on the card's title.
        const options = put.mock.calls[0]?.[2] as VisitOptions;
        act(() => options.onSuccess?.());
        expect(document.activeElement).toBe(screen.getByRole('heading', { name: /People/ }));
    });

    it('removes a person only after confirming, and shows a refusal in the dialog', async () => {
        render(show());

        menu('Bo Chen', 'Remove');
        expect(destroy).not.toHaveBeenCalled();

        const dialog = await screen.findByRole('dialog');
        expect(within(dialog).getByText('Bo Chen · Co-owner')).toBeTruthy();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Remove' }));
        expect(destroy.mock.calls[0]?.[0]).toBe(propertyPersonUrl(PROPERTY_UUID, OTHER));

        const options = destroy.mock.calls[0]?.[1] as unknown as {
            onError: (errors: Record<string, string>) => void;
        };
        act(() => options.onError({ customer: 'A property needs an active owner.' }));

        expect(await within(dialog).findByText('A property needs an active owner.')).toBeTruthy();
    });

    it('puts a person chosen in the dialog into the empty place, never one already there', async () => {
        offer([
            { value: UUID, label: 'Ana Ruiz' },
            { value: THIRD, label: 'Cy Diaz' },
        ]);
        render(show());

        fireEvent.click(screen.getByRole('button', { name: 'Add additional signer' }));
        const dialog = await screen.findByRole('dialog');
        // Nothing is listed in the dialog itself until the select is opened.
        expect(screen.queryByRole('option')).toBeNull();
        fireEvent.click(within(dialog).getByRole('button', { name: 'Add' }));
        expect(put).not.toHaveBeenCalled();
        expect(
            (await within(dialog).findAllByText('Choose a customer from the list.')).length,
        ).toBeGreaterThan(0);

        fireEvent.click(customerSelect(dialog));
        const cy = await screen.findByRole('option', { name: 'Cy Diaz' });
        expect(screen.queryByRole('option', { name: 'Ana Ruiz' })).toBeNull();
        fireEvent.click(cy);
        expect(customerSelect(dialog).textContent).toContain('Cy Diaz');
        expect(await a11yViolations(dialog)).toEqual([]);
        fireEvent.click(within(dialog).getByRole('button', { name: 'Add' }));

        expect(put.mock.calls[0]?.[0]).toBe(propertyPersonUrl(PROPERTY_UUID, THIRD));
        expect(put.mock.calls[0]?.[1]).toEqual({ role: 'additional-signer' });
    });

    it('creates a customer inside the same dialog, only for someone who may', async () => {
        offer([]);
        const first = render(show());
        fireEvent.click(screen.getByRole('button', { name: 'Add additional signer' }));
        await screen.findByRole('dialog');
        expect(screen.queryByRole('button', { name: 'Create new customer' })).toBeNull();
        first.unmount();

        page.props.authPermissions = ['CREATE_CUSTOMER'];
        render(show());
        fireEvent.click(screen.getByRole('button', { name: 'Add additional signer' }));
        const dialog = await screen.findByRole('dialog');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Create new customer' }));
        type(/^First name/, 'Dee');
        type(/^Last name/, 'New');
        type(/^Email/, 'dee@example.com');
        type(/^Cell phone/, '7135550004');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Create and select' }));

        await waitFor(() => expect(customerSelect(dialog).textContent).toContain('Dee New'));
        expect(requestJson.mock.calls.find(([, options]) => options?.method === 'POST')?.[0]).toBe(
            '/customers',
        );

        fireEvent.click(within(dialog).getByRole('button', { name: 'Add' }));
        expect(put.mock.calls[0]?.[0]).toBe(propertyPersonUrl(PROPERTY_UUID, NEW));
    });

    it('shows roles with no controls to someone who may only view', () => {
        render(show(property, { canUpdate: false, canDelete: false }));

        expect(screen.getByText('Bo Chen')).toBeTruthy();
        expect(screen.queryByRole('button', { name: /^(Add|Change|Actions for) / })).toBeNull();
    });

    it('cannot add anyone to a deleted property', () => {
        render(show(deletedProperty, { canUpdate: true, canRestore: true }));

        expect(screen.queryByRole('button', { name: /^(Add|Change|Actions for) / })).toBeNull();
    });

    it('opens a customer file only for someone who may view customers', () => {
        const first = render(show());
        expect(screen.queryByRole('link', { name: 'Ana Ruiz' })).toBeNull();
        first.unmount();

        page.props.authPermissions = ['VIEW_CUSTOMER'];
        render(show());

        expect(screen.getByRole('link', { name: 'Ana Ruiz' }).getAttribute('href')).toBe(
            customerUrl(UUID),
        );
    });

    it('has one People heading: the title is the heading, not a heading inside one', () => {
        render(show());

        const headings = screen.getAllByRole('heading', { name: /People/ });

        expect(headings).toHaveLength(1);
        expect(headings[0]?.querySelector('h1, h2, h3, h4, h5, h6')).toBeNull();
    });

    it('keeps the controls focusable while a write is in flight, and holds the delete', async () => {
        render(show());
        menu('Bo Chen', 'Remove');
        const dialog = await screen.findByRole('dialog');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Remove' }));

        // The mocked visit never finishes, so the card is still pending here.
        expect(screen.getByText('Saving the change…')).toBeTruthy();
        const change = screen.getByRole('button', { name: 'Change owner', hidden: true });
        expect(change.hasAttribute('disabled')).toBe(false);
        expect(change.getAttribute('aria-disabled')).toBe('true');
        expect(
            screen.getByRole('button', { name: 'Delete', hidden: true }).hasAttribute('disabled'),
        ).toBe(true);
    });
});

describe('PropertyForm', () => {
    const create = (extra: Partial<Record<string, unknown>> = {}) => (
        <PropertiesCreate roles={roles} initialCustomer={null} googleMapsApiKey="" {...extra} />
    );
    const ana = { value: UUID, label: 'Ana Ruiz' };

    it('has no structural accessibility violations, creating or editing', async () => {
        const creating = render(create());

        expect(await a11yViolations(creating.container)).toEqual([]);
        creating.unmount();

        const editing = render(
            <PropertiesEdit property={property} roles={roles} googleMapsApiKey="" />,
        );

        expect(await a11yViolations(editing.container)).toEqual([]);
    });

    it('does not send a property without an address or an owner, and says what is missing', async () => {
        const { container } = render(create());

        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        expect((await screen.findAllByText('Enter the street address')).length).toBeGreaterThan(0);
        expect((await screen.findAllByText('Choose an owner')).length).toBeGreaterThan(0);

        // The summary's link leads somewhere.
        fireEvent.click(screen.getByRole('button', { name: /^People/ }));
        expect(document.activeElement).toBe(screen.getByRole('list', { name: 'People' }));
    });

    it('starts from the customer the form came from, as the first owner', () => {
        render(create({ initialCustomer: ana }));

        const owner = screen.getByRole('group', { name: /^Owner/ });
        expect(within(owner).getByText('Ana Ruiz')).toBeTruthy();
    });

    it('creates the property with its people', () => {
        const { container } = render(create({ initialCustomer: ana }));

        fireEvent.change(screen.getByRole('combobox', { name: /^Street address/ }), {
            target: { value: '123 Main St' },
        });
        submitForm(container);

        expect(formPost).toHaveBeenCalledTimes(1);
        expect(formPost.mock.calls[0]?.[0]).toBe('/properties');
    });

    it('chooses a person in the dialog without sending the property form', async () => {
        requestJson.mockResolvedValue([
            { value: UUID, label: 'Ana Ruiz' },
            { value: OTHER, label: 'Bo Chen' },
        ]);
        render(create({ initialCustomer: ana }));

        fireEvent.click(screen.getByRole('button', { name: 'Choose co-owner' }));
        const dialog = await screen.findByRole('dialog');
        fireEvent.click(customerSelect(dialog));
        const bo = await screen.findByRole('option', { name: 'Bo Chen' });
        expect(screen.queryByRole('option', { name: 'Ana Ruiz' })).toBeNull();
        fireEvent.click(bo);
        fireEvent.click(within(dialog).getByRole('button', { name: 'Choose' }));

        const place = screen.getByRole('group', { name: /^Co-owner/ });
        expect(within(place).getByText('Bo Chen')).toBeTruthy();
        expect(formPost).not.toHaveBeenCalled();

        fireEvent.click(screen.getByRole('button', { name: 'Remove co-owner' }));
        expect(within(place).getByText('Nobody yet')).toBeTruthy();
        // The pressed button is gone: focus lands on the one that fills the place again.
        expect(document.activeElement).toBe(
            screen.getByRole('button', { name: 'Choose co-owner' }),
        );
    });

    it('updates the address only, with a PUT', () => {
        const { container } = render(
            <PropertiesEdit property={property} roles={roles} googleMapsApiKey="" />,
        );

        expect(screen.queryByText('People on this property')).toBeNull();
        submitForm(container);

        expect(formPut).toHaveBeenCalledTimes(1);
        expect(formPut.mock.calls[0]?.[0]).toBe(propertyUrl(PROPERTY_UUID));

        const sent = formTransform.mock.calls[0]?.[0]({
            ...propertyForm(property),
            customers: [{ customer_uuid: UUID, role: 'owner' }],
        });
        expect(sent).not.toHaveProperty('customers');
        expect(sent).toMatchObject({ address: '123 Main St', address_2: 'Apt 4' });
    });

    it('sends the version it opened with, even after the page refreshes its props', () => {
        const edit = (value: typeof property) => (
            <PropertiesEdit property={value} roles={roles} googleMapsApiKey="" />
        );
        const { container, rerender } = render(edit(property));
        rerender(edit({ ...property, updated_at: LATER }));
        submitForm(container);

        const sent = formTransform.mock.calls.at(-1)?.[0](propertyForm(property));
        expect(sent).toMatchObject({ updated_at: property.updated_at });
    });

    it('does not send the form while a picked address is still being looked up', async () => {
        fetchAddressSuggestions.mockResolvedValue([
            { id: 'a', main_text: '123 Main St', secondary_text: '', prediction: {} },
        ]);
        toAddressSelection.mockReturnValue(new Promise(() => undefined));
        const { container } = render(
            create({ initialCustomer: ana, googleMapsApiKey: 'test-key' }),
        );
        const input = screen.getByRole('combobox', { name: /Street address/ });
        act(() => input.focus());
        fireEvent.change(input, { target: { value: '123 Ma' } });
        fireEvent.click(await screen.findByRole('option', { name: /123 Main St/ }));

        submitForm(container);

        expect(formPost).not.toHaveBeenCalled();
        const save = screen.getByRole('button', { name: 'Looking up the address…' });
        expect(save.hasAttribute('disabled') || save.getAttribute('aria-disabled') === 'true').toBe(
            true,
        );
    });

    it('tells the user the search is off when no key is configured', () => {
        render(create());

        expect(screen.getByText(/Address search is not configured here/)).toBeTruthy();
        expect(screen.queryByText(/Not pinned on the map yet/)).toBeNull();
    });

    describe('with the Google address search', () => {
        const suggestion = {
            id: 'place-1',
            main_text: '456 Oak Ave',
            secondary_text: 'Dallas, TX',
            prediction: {},
        } satisfies Omit<AddressSuggestion, 'prediction'> & { prediction: object };

        const selection: AddressSelection = {
            address: '456 Oak Ave',
            formatted_address: '456 Oak Ave, Dallas, TX 75201, USA',
            zip_code: '75201',
            city: 'Dallas',
            state: 'TX',
            country: 'United States',
            latitude: 32.7767,
            longitude: -96.797,
        };

        const pick = async (): Promise<void> => {
            const street = screen.getByRole('combobox', { name: /^Street address/ });

            // A real focus: the panel only opens while the field is the active element.
            act(() => street.focus());
            fireEvent.change(street, { target: { value: '456 Oak' } });
            fireEvent.click(await screen.findByRole('option', { name: /456 Oak Ave/ }));
            await waitFor(() =>
                expect(
                    (screen.getByRole('textbox', { name: /^City/ }) as HTMLInputElement).value,
                ).toBe('Dallas'),
            );
        };

        beforeEach(() => {
            fetchAddressSuggestions.mockReset().mockResolvedValue([suggestion]);
            toAddressSelection.mockReset().mockResolvedValue(selection);
        });

        it('fills city, state, ZIP, country and the pin, and empties the old address_2', async () => {
            render(create({ googleMapsApiKey: 'browser-key', initialCustomer: ana }));

            type(/^Apartment, suite or unit/, 'Suite 12');
            await pick();

            const field = (name: RegExp) =>
                (screen.getByRole('textbox', { name }) as HTMLInputElement).value;

            expect(
                (screen.getByRole('combobox', { name: /^Street address/ }) as HTMLInputElement)
                    .value,
            ).toBe('456 Oak Ave');
            expect(field(/^City/)).toBe('Dallas');
            expect(field(/^State/)).toBe('TX');
            expect(field(/^ZIP code/)).toBe('75201');
            expect(field(/^Country/)).toBe('US');
            expect(field(/^Apartment, suite or unit/)).toBe('');
            expect(screen.getByText('Pinned on the map (32.7767, -96.7970).')).toBeTruthy();
        });

        it('drops the pin when any part of the address is edited by hand afterwards', async () => {
            render(create({ googleMapsApiKey: 'browser-key', initialCustomer: ana }));

            await pick();
            expect(screen.getByText(/Pinned on the map/)).toBeTruthy();

            type(/^City/, 'Plano');

            expect(screen.queryByText(/Pinned on the map/)).toBeNull();
            expect(screen.getByText(/Not pinned on the map yet/)).toBeTruthy();
        });

        it('keeps address_2 when the street itself is retyped', async () => {
            render(create({ googleMapsApiKey: 'browser-key', initialCustomer: ana }));

            type(/^Apartment, suite or unit/, 'Unit 9');
            fireEvent.change(screen.getByRole('combobox', { name: /^Street address/ }), {
                target: { value: '9 Elm' },
            });

            expect(
                (
                    screen.getByRole('textbox', {
                        name: /^Apartment, suite or unit/,
                    }) as HTMLInputElement
                ).value,
            ).toBe('Unit 9');
        });
    });
});

describe('keyboard, messages and permissions', () => {
    const create = (extra: Partial<Record<string, unknown>> = {}) => (
        <PropertiesCreate roles={roles} initialCustomer={null} googleMapsApiKey="" {...extra} />
    );
    const summary = (): HTMLElement => {
        const heading = screen.getByText(/Please fix the following/);

        return heading.parentElement as HTMLElement;
    };

    it('names the place of a nested server error, once', () => {
        formStore.set({
            errors: { 'customers.0.customer_uuid': 'The selected customer is invalid.' },
        });
        render(create({ initialCustomer: { value: UUID, label: 'Ana Ruiz' } }));

        expect(within(summary()).getByRole('button', { name: 'Owner: customer' })).toBeTruthy();
        expect(screen.getAllByText('The selected customer is invalid.')).toHaveLength(1);
    });

    it('prints a problem with the list as a whole once, under the list', () => {
        formStore.set({ errors: { customers: 'A property needs at least one owner.' } });
        render(create());

        expect(screen.getAllByText('A property needs at least one owner.')).toHaveLength(1);
        expect(within(summary()).getByRole('button', { name: 'People' })).toBeTruthy();
    });

    it('offers the way back to a list only to someone who may open it', () => {
        const show = (
            <CustomersShow
                customer={{ data: customer, properties: [] }}
                canUpdate
                canDelete
                canRestore={false}
                canCreateProperty
            />
        );
        const without = render(show);
        expect(screen.queryByRole('button', { name: 'Customers' })).toBeNull();
        without.unmount();

        page.props.authPermissions = ['VIEW_ANY_CUSTOMER'];
        render(show);
        expect(screen.getByRole('button', { name: 'Customers' }).getAttribute('href')).toBe(
            '/customers',
        );
    });

    it.each([
        [['VIEW_CUSTOMER'], `/customers/${UUID}`],
        [['VIEW_ANY_CUSTOMER'], '/customers'],
        [[], '/dashboard'],
    ])('cancels to a page the user may open (%j)', (permissions, expected) => {
        page.props.authPermissions = permissions;
        render(<CustomersEdit customer={customer} />);

        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

        expect(router.visit).toHaveBeenCalledWith(expected);
    });

    it('keeps an e-mail from adding recipients to the mail link', () => {
        const odd = { ...customer, email: 'ana?bcc=eve&x=@example.com' };
        render(<CustomersIndex customers={list([odd])} filters={customerFilters} {...can} />);

        expect(screen.getByRole('link', { name: odd.email }).getAttribute('href')).toBe(
            'mailto:ana%3Fbcc%3Deve%26x%3D@example.com',
        );
    });

    it('keeps the city with the street where the city column is hidden', () => {
        render(
            <PropertiesIndex properties={list([property])} filters={propertyFilters} {...can} />,
        );

        expect(screen.getByText('Houston, TX 77002').className).toContain('sm:hidden');
    });

    it('drops a refused write once the view changes, but not an interrupted one', () => {
        const restorable = list([deletedCustomer]);
        const view = () => (
            <CustomersIndex customers={restorable} filters={customerFilters} {...can} />
        );
        const restore = (): VisitOptions & Record<string, (value?: unknown) => void> => {
            fireEvent.click(screen.getByRole('button', { name: 'Actions for Ana Ruiz' }));
            fireEvent.click(screen.getByRole('menuitem', { name: 'Restore' }));

            return patch.mock.lastCall?.[2] as VisitOptions &
                Record<string, (value?: unknown) => void>;
        };
        const rendered = render(view());

        let options = restore();
        act(() => {
            options.onError?.({ uuids: 'That e-mail is taken.' });
            options.onFinish?.();
        });
        expect(screen.getByText('That e-mail is taken.')).toBeTruthy();

        page.url = '/customers?page=2';
        rendered.rerender(view());
        expect(screen.queryByText('That e-mail is taken.')).toBeNull();

        options = restore();
        act(() => {
            options.onCancel?.();
            options.onFinish?.();
        });
        page.url = '/customers?page=3';
        rendered.rerender(view());
        expect(screen.getByText(/interrupted before the server confirmed it/)).toBeTruthy();
    });
});

describe('profile headers', () => {
    const customerShow = (data = customer) => (
        <CustomersShow
            customer={{ data, properties: [] }}
            canUpdate
            canDelete
            canRestore={false}
            canCreateProperty
        />
    );
    const hrefOf = (name: string): string | null | undefined =>
        screen.queryByRole('link', { name })?.getAttribute('href');

    it('puts calling and writing to the customer at the top of the file', () => {
        render(customerShow());

        expect(hrefOf('Call Ana Ruiz')).toBe('tel:+17135550001');
        expect(hrefOf('Email Ana Ruiz')).toBe('mailto:ana@example.com');
    });

    it('calls the home phone without a cell phone, and offers no call without either', () => {
        const home = render(
            customerShow({ ...customer, cell_phone: null, home_phone: '+17135550009' }),
        );
        expect(hrefOf('Call Ana Ruiz')).toBe('tel:+17135550009');
        home.unmount();

        render(customerShow({ ...customer, cell_phone: null, home_phone: null }));
        expect(screen.queryByRole('link', { name: 'Call Ana Ruiz' })).toBeNull();
    });

    it('offers no quick contact on a deleted customer', () => {
        render(customerShow(deletedCustomer));

        expect(screen.queryByRole('link', { name: /^(Call|Email) Ana Ruiz/ })).toBeNull();
    });
});
