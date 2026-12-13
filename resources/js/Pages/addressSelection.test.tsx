// @vitest-environment jsdom
/**
 * Picking a Google address empties address line 2: the previous apartment or
 * suite does not belong to the new place. The property form covers the same rule
 * in its module test.
 */
import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { AddressSelection } from '@/lib/google-maps';
import LeadForm from '@/Modules/LeadAppointment/components/LeadForm';
import { emptyLeadFormValues } from '@/Modules/LeadAppointment/schemas/lead';
import { toProfileAddressForm } from '@/Modules/Users/schemas/profileSettings';
import { toUserProfileForm } from '@/Modules/Users/schemas/userProfile';
import CompanyAddressPanel from './CompanyData/components/CompanyAddressPanel';
import AddressSection from './Settings/components/AddressSection';
import UserProfileFields from './Users/components/UserProfileFields';

const { lookup, selection } = vi.hoisted(() => ({
    /** Delivers a lookup started by "Start lookup", as a late Google answer does. */
    lookup: { finish: (): void => undefined },
    selection: {
        address: '456 Oak Ave',
        formatted_address: '456 Oak Ave, Dallas, TX 75201, USA',
        zip_code: '75201',
        city: 'Dallas',
        state: 'TX',
        country: 'United States',
        latitude: 32.7767,
        longitude: -96.797,
    } satisfies AddressSelection,
}));

// The search itself has its own tests; here only the form's reaction matters.
vi.mock('@/Components/Forms/AddressAutocompleteField', () => ({
    default: ({ onAddressSelect }: { onAddressSelect?: (value: AddressSelection) => void }) => (
        <>
            <button type="button" onClick={() => onAddressSelect?.(selection)}>
                Pick address
            </button>
            {/* The real field also keeps the callback it had when the user picked. */}
            <button
                type="button"
                onClick={() => {
                    lookup.finish = () => onAddressSelect?.(selection);
                }}
            >
                Start lookup
            </button>
        </>
    ),
}));

function Lead() {
    const [values, setValues] = useState({ ...emptyLeadFormValues, address_2: 'Apt 4' });

    return (
        <LeadForm
            values={values}
            errors={{}}
            options={{ regions: [], owners: [] }}
            mode="create"
            googleMapsApiKey="browser-key"
            onChange={setValues}
            onBlur={() => undefined}
        />
    );
}

/** Wired as Leads/Create wires it: the real Inertia form. */
function LeadPage() {
    const form = useForm({ ...emptyLeadFormValues });

    return (
        <LeadForm
            values={form.data}
            errors={{}}
            options={{ regions: [], owners: [] }}
            mode="create"
            googleMapsApiKey="browser-key"
            onChange={(change) => form.setData(change)}
            onBlur={() => undefined}
        />
    );
}

function Company() {
    const [data, setData] = useState({
        updated_at: '',
        name: '',
        company_name: '',
        email: '',
        phone: '',
        description: '',
        nif_nipc: '',
        nie: '',
        bank_beneficiary: '',
        bank_iban: '',
        bank_bic: '',
        bank_name: '',
        invoice_notes: '',
        address: '123 Main St',
        address_2: 'Apt 4',
        zip_code: '',
        city: '',
        state: '',
        country: '',
        country_code: '',
        latitude: '',
        longitude: '',
        website: '',
        facebook_link: '',
        instagram_link: '',
        linkedin_link: '',
        twitter_link: '',
        tiktok_link: '',
    });

    return (
        <CompanyAddressPanel
            apiKey="browser-key"
            form={{ data }}
            errors={{}}
            onBlur={() => undefined}
            canUpdate
            setField={(field, value) => setData((previous) => ({ ...previous, [field]: value }))}
            setFields={(patch) => setData((previous) => ({ ...previous, ...patch }))}
        />
    );
}

function Settings() {
    const form = useForm({ ...toProfileAddressForm(), address_2: 'Apt 4' });

    return <AddressSection apiKey="browser-key" form={form} errors={{}} onBlur={() => undefined} />;
}

function User() {
    const [data, setData] = useState({ ...toUserProfileForm(), address_2: 'Apt 4' });
    const idle = { state: 'idle' as const, message: '' };

    return (
        <UserProfileFields
            data={data}
            errors={{}}
            onChange={(key, value) => setData((previous) => ({ ...previous, [key]: value }))}
            onPatch={(patch) => setData((previous) => ({ ...previous, ...patch }))}
            onBlur={() => undefined}
            availability={{ username: idle, email: idle }}
            googleMapsApiKey="browser-key"
        />
    );
}

afterEach(cleanup);

describe('picking an address empties address line 2', () => {
    it.each([
        ['lead', Lead],
        ['company profile', Company],
        ['profile settings', Settings],
        ['user', User],
    ])('in the %s form', (_name, Form) => {
        render(<Form />);

        const line2 = () =>
            (screen.getByRole('textbox', { name: /^Address line 2/ }) as HTMLInputElement).value;

        expect(line2()).toBe('Apt 4');
        fireEvent.click(screen.getByRole('button', { name: 'Pick address' }));

        expect(line2()).toBe('');
    });
});

describe('a lead address that arrives late', () => {
    it('keeps what was typed while it was loading', () => {
        render(<LeadPage />);

        const field = (name: RegExp) => screen.getByRole('textbox', { name }) as HTMLInputElement;

        fireEvent.click(screen.getByRole('button', { name: 'Start lookup' }));
        fireEvent.change(field(/^First name/), { target: { value: 'Maria' } });
        act(() => lookup.finish());

        expect(field(/^First name/).value).toBe('Maria');
        expect(field(/^City/).value).toBe('Dallas');
    });
});
