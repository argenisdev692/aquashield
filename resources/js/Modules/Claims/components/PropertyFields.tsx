/**
 * Step 2: an existing property, or a new one with the same address search as the
 * property form. Picking a match fills the city, state, ZIP and map pin.
 */
import { Home } from 'lucide-react';
import { useState } from 'react';
import {
    AddressAutocompleteField,
    FilterSelectField,
    SelectField,
    TextField,
    type AddressSelection,
    type SelectOption,
} from '@/Components/Forms';
import { ALREADY_ON_PROPERTY, SIGNER_ROLES } from '../definitions';
import { searchClaimOptions } from '../hooks/claimRequests';
import type { NewProperty } from '../schemas/claim';
import ChoiceToggle from './ChoiceToggle';
import ClaimSection from './ClaimSection';
import type { ClaimFormApi } from './formApi';

const ROLE_OPTIONS = [
    { value: ALREADY_ON_PROPERTY, label: 'Already on this property' },
    ...SIGNER_ROLES.map(({ value, label }) => ({ value, label })),
];

const searchProperties = (query: string, signal: AbortSignal) =>
    searchClaimOptions('properties', query, signal);

export default function PropertyFields({
    form,
    googleMapsApiKey = '',
    editing = false,
}: {
    form: ClaimFormApi;
    googleMapsApiKey?: string;
    editing?: boolean;
}) {
    const { data, disabled } = form;
    const property = data.new_property;
    // The select reports a value; the draft keeps the address with it.
    const [found, setFound] = useState<SelectOption[]>([]);

    const change = (patch: Partial<NewProperty>): void => {
        // A hand edit of the address: the old map pin no longer describes it.
        form.setField('new_property', { ...property, latitude: '', longitude: '', ...patch });
        form.clearErrors(['property', 'property_uuid']);
    };

    const onAddressSelect = (selection: AddressSelection): void => {
        change({
            address: selection.address,
            address_2: '',
            city: selection.city,
            state: selection.state,
            zip_code: selection.zip_code,
            country: 'US',
            latitude: String(selection.latitude ?? ''),
            longitude: String(selection.longitude ?? ''),
        });
    };

    const text = (field: keyof NewProperty, label: string, maxLength: number) => (
        <TextField
            name={`property.${field}`}
            label={label}
            value={property[field]}
            error={form.errorFor(`property.${field}`)}
            disabled={disabled}
            onChange={(value) => change({ [field]: value })}
            maxLength={maxLength}
        />
    );

    return (
        <ClaimSection
            icon={Home}
            title="Property"
            description="Where the damage happened. Pick a property or register a new one."
        >
            {editing ? null : (
                <ChoiceToggle<'existing' | 'new'>
                    label="Property source"
                    value={data.property_mode}
                    options={[
                        { value: 'new', label: 'New property' },
                        { value: 'existing', label: 'Existing property' },
                    ]}
                    onChange={(mode) => {
                        form.setField('property_mode', mode);
                        form.clearErrors(['property', 'property_uuid', 'customer_role']);
                    }}
                />
            )}

            {data.property_mode === 'existing' ? (
                <div className="grid gap-4 sm:grid-cols-2">
                    <FilterSelectField
                        name="property_uuid"
                        label="Property"
                        value={data.property_uuid || null}
                        options={
                            data.property_uuid === ''
                                ? undefined
                                : [{ value: data.property_uuid, label: data.property_label }]
                        }
                        fetcher={async (query, signal) => {
                            const options = await searchProperties(query, signal);
                            setFound(options);

                            return options;
                        }}
                        onChange={(value) => {
                            const uuid = value === null ? '' : String(value);
                            form.setField('property_uuid', uuid);
                            form.setField(
                                'property_label',
                                String(
                                    found.find((option) => option.value === uuid)?.label ?? uuid,
                                ),
                            );
                        }}
                        error={form.errorFor('property_uuid')}
                        placeholder="Choose a property"
                        searchPlaceholder="Search by address…"
                        emptyText="No properties found."
                        disabled={disabled}
                        required
                    />
                    <SelectField
                        name="customer_role"
                        label="Customer's role on this property"
                        value={data.customer_role}
                        options={ROLE_OPTIONS}
                        onChange={(value) =>
                            form.setField('customer_role', value ?? ALREADY_ON_PROPERTY)
                        }
                        error={form.errorFor('customer_role')}
                        hint="Needed when the customer is not on the property yet."
                        disabled={disabled}
                    />
                </div>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="sm:col-span-2">
                        <AddressAutocompleteField
                            label="Street address"
                            name="property.address"
                            value={property.address}
                            onChange={(value) => change({ address: value })}
                            onAddressSelect={onAddressSelect}
                            error={form.errorFor('property.address')}
                            apiKey={googleMapsApiKey}
                            disabled={disabled}
                            placeholder="Start typing a US street address"
                            required
                        />
                    </div>
                    {text('address_2', 'Apartment, suite or unit', 255)}
                    {text('city', 'City', 120)}
                    {text('state', 'State', 60)}
                    {text('zip_code', 'ZIP code', 20)}
                </div>
            )}

            <div className="sm:max-w-48">
                <TextField
                    name="number_of_floors"
                    label="Number of floors"
                    value={data.number_of_floors}
                    error={form.errorFor('number_of_floors')}
                    inputMode="numeric"
                    disabled={disabled}
                    onChange={(value) =>
                        form.setField('number_of_floors', value.replace(/\D/g, '').slice(0, 3))
                    }
                />
            </div>
        </ClaimSection>
    );
}
