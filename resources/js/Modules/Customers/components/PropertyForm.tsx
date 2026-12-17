/**
 * Create and edit share the address block; only a new property also collects
 * who is on it (an edit changes the address, and people move through their own
 * endpoints on the property's page).
 *
 * The street line is a Google Places search. Picking a match fills city, state,
 * ZIP, country and the map pin in one write. `address_2` (apartment, suite,
 * unit) is deliberately never touched by it: that part is typed by hand and a
 * search result must never overwrite it. Editing the street or any part of the
 * address by hand drops the pin, because coordinates for a different address
 * are worse than none.
 */
import { router, usePage } from '@inertiajs/react';
import { Home, MapPin, MapPinned, Users } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    AddressAutocompleteField,
    FormAlert,
    FormErrorSummary,
    StickyFormBar,
    TextField,
    UnsavedChangesDialog,
    type AddressSelection,
} from '@/Components/Forms';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import {
    focusFieldByName,
    useFocusOnRejection,
    useUnsavedChangesWarning,
    useZodForm,
} from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import {
    cancelTarget,
    customerUrl,
    peopleSummary,
    propertyUrl,
    PROPERTIES,
    singleLineAddress,
    type Option,
    type Property,
} from '../definitions';
import {
    addressPayload,
    coordinateText,
    PROPERTY_ADDRESS_MAX,
    propertyForm,
    propertyFormSchema,
} from '../schemas/property';
import PropertyPeopleFields from './PropertyPeopleFields';

const LABELS: Record<string, string> = {
    address: 'Street address',
    address_2: 'Apartment, suite or unit',
    city: 'City',
    state: 'State',
    zip_code: 'ZIP code',
    country: 'Country',
    latitude: 'Latitude',
    longitude: 'Longitude',
    customers: 'People',
    updated_at: 'Newer changes',
};

interface PropertyFormProps {
    /** Present when editing. */
    property?: Property;
    roles: Option[];
    /** Browser key from the server page props. Public by design. */
    googleMapsApiKey: string;
    /** The customer the form was started from (create only). */
    initialCustomer?: Option | null;
}

const NO_SEED: Option[] = [];

/**
 * The control that answers for an error with none of its own: a role is changed
 * through its place's person, and the pin through the address search.
 */
const focusTarget = (field: string): string =>
    field === 'latitude' || field === 'longitude'
        ? 'address'
        : field.replace(/^(customers\.\d+\.)role$/, '$1customer_uuid');

/** Four decimals is about ten metres: enough to read, never the stored precision. */
const shortCoordinate = (value: string): string => Number(value).toFixed(4);

export default function PropertyForm({
    property,
    roles,
    googleMapsApiKey,
    initialCustomer = null,
}: PropertyFormProps) {
    const editing = property !== undefined;
    const searchEnabled = googleMapsApiKey.trim() !== '';
    const { authPermissions } = usePage().props;
    const {
        form,
        errors,
        nestedErrors,
        fieldError,
        submit,
        submitAttempts,
        touch,
        setField,
        setFields,
    } = useZodForm({
        initial: propertyForm(property, initialCustomer?.value),
        schema: propertyFormSchema(!editing),
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    // Read once: a refused save refreshes the props, and must not adopt the newer version.
    const [openedVersion] = useState(property?.updated_at ?? null);
    // A picked address whose city, ZIP and pin have not arrived yet.
    const [locating, setLocating] = useState(false);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const { data } = form;
    const pinned = data.latitude !== '' && data.longitude !== '';
    const cancelHref = cancelTarget(authPermissions, [
        ...(editing ? [['VIEW_PROPERTY', propertyUrl(property.uuid)] as const] : []),
        ...(initialCustomer === null
            ? []
            : [['VIEW_CUSTOMER', customerUrl(initialCustomer.value)] as const]),
        ['VIEW_ANY_PROPERTY', propertyUrl()],
    ]);
    const listed = peopleSummary(
        errors,
        nestedErrors,
        data.customers.map(
            (person) => roles.find((option) => option.value === person.role)?.label ?? person.role,
        ),
    );
    const summary =
        singleLineAddress({
            address: data.address,
            address2: data.address_2,
            city: data.city,
            state: data.state,
            zip_code: data.zip_code,
        }) || `New ${PROPERTIES.singular}`;

    /** A hand edit of any address part: the old pin no longer describes it. */
    const editAddress = (patch: Partial<typeof data>): void => {
        setFields({ ...patch, latitude: '', longitude: '' });
    };

    const onAddressSelect = (selection: AddressSelection): void => {
        setFields({
            address: selection.address,
            // A new place: the previous apartment or suite does not belong to it.
            address_2: '',
            city: selection.city,
            state: selection.state,
            zip_code: selection.zip_code,
            // The search is limited to US addresses, and the field re-checks it.
            country: 'US',
            latitude: coordinateText(selection.latitude),
            longitude: coordinateText(selection.longitude),
        });
    };

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing || locating) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            const handlers = writeFailureHandlers(
                setSubmitError,
                `The ${PROPERTIES.singular} could not be saved. Try again.`,
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors' as const,
                onHttpException: handlers.onHttpException,
                onNetworkError: handlers.onNetworkError,
            };

            if (editing) {
                form.transform((values) => ({
                    ...addressPayload(values),
                    updated_at: openedVersion,
                }));
                form.put(propertyUrl(property.uuid), options);
            } else {
                form.post(propertyUrl(), options);
            }
        });
    };

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="flex w-full flex-col gap-6"
                noValidate
                inert={form.processing}
            >
                <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                    <FormAlert message={submitError} />
                    <FormErrorSummary
                        errors={listed.errors}
                        labels={{ ...LABELS, ...listed.labels }}
                        submitAttempts={submitAttempts}
                        onFieldFocus={(field) => focusFieldByName(focusTarget(field))}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Home className="size-4 text-aq-accent" aria-hidden="true" />
                            Address
                        </CardTitle>
                        <CardDescription>
                            {searchEnabled
                                ? 'Start typing the street and pick the match: city, state, ZIP and the map pin fill in for you. Then add the apartment or suite, if there is one.'
                                : 'Address search is not configured here, so type the address by hand. The apartment or suite goes on its own line.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <AddressAutocompleteField
                                label={LABELS.address}
                                name="address"
                                value={data.address}
                                onChange={(value) => editAddress({ address: value })}
                                onAddressSelect={onAddressSelect}
                                onLookupChange={setLocating}
                                onBlur={() => touch('address')}
                                error={errors.address}
                                apiKey={googleMapsApiKey}
                                disabled={form.processing}
                                placeholder={
                                    searchEnabled
                                        ? 'Start typing a US street address'
                                        : 'Street number and name'
                                }
                                required
                            />
                        </div>

                        <div className="sm:col-span-2">
                            <TextField
                                name="address_2"
                                label={LABELS.address_2}
                                value={data.address_2}
                                error={errors.address_2}
                                disabled={form.processing}
                                onBlur={() => touch('address_2')}
                                onChange={(value) => setField('address_2', value)}
                                maxLength={PROPERTY_ADDRESS_MAX}
                                autocomplete="address-line2"
                                placeholder="Apt 4B, Suite 200, Unit 7…"
                                hint="Optional. Cleared when you pick an address from the search."
                            />
                        </div>

                        <TextField
                            name="city"
                            label={LABELS.city}
                            value={data.city}
                            error={errors.city}
                            disabled={form.processing}
                            onBlur={() => touch('city')}
                            onChange={(value) => editAddress({ city: value })}
                            maxLength={120}
                            autocomplete="address-level2"
                        />
                        <TextField
                            name="state"
                            label={LABELS.state}
                            value={data.state}
                            error={errors.state}
                            disabled={form.processing}
                            onBlur={() => touch('state')}
                            onChange={(value) => editAddress({ state: value })}
                            maxLength={60}
                            autocomplete="address-level1"
                            autoCapitalize="characters"
                        />
                        <TextField
                            name="zip_code"
                            label={LABELS.zip_code}
                            value={data.zip_code}
                            error={errors.zip_code}
                            disabled={form.processing}
                            onBlur={() => touch('zip_code')}
                            onChange={(value) => editAddress({ zip_code: value })}
                            maxLength={20}
                            autocomplete="postal-code"
                        />
                        <TextField
                            name="country"
                            label={LABELS.country}
                            value={data.country}
                            error={errors.country}
                            disabled={form.processing}
                            onBlur={() => touch('country')}
                            onChange={(value) =>
                                editAddress({
                                    country: value
                                        .replace(/[^A-Za-z]/g, '')
                                        .slice(0, 2)
                                        .toUpperCase(),
                                })
                            }
                            maxLength={2}
                            autocomplete="country"
                            autoCapitalize="characters"
                            hint="Two-letter code, for example US."
                        />

                        {searchEnabled || pinned ? (
                            <p
                                role="status"
                                className={`flex items-center gap-2 rounded-lg px-3 py-2 text-xs sm:col-span-2 ${
                                    pinned
                                        ? 'bg-aq-success/10 text-aq-success-strong'
                                        : 'bg-surface-100 text-surface-600 dark:bg-surface-800 dark:text-surface-300'
                                }`}
                            >
                                {pinned ? (
                                    <MapPinned className="size-4 shrink-0" aria-hidden="true" />
                                ) : (
                                    <MapPin className="size-4 shrink-0" aria-hidden="true" />
                                )}
                                {pinned
                                    ? `Pinned on the map (${shortCoordinate(data.latitude)}, ${shortCoordinate(data.longitude)}).`
                                    : 'Not pinned on the map yet. Pick a suggestion from the address search to pin it.'}
                            </p>
                        ) : null}
                    </CardContent>
                </Card>

                {editing ? null : (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Users className="size-4 text-aq-accent" aria-hidden="true" />
                                People on this property
                            </CardTitle>
                            <CardDescription>
                                Who owns it or signs for it. A property is created together with its
                                first owner.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <PropertyPeopleFields
                                people={data.customers}
                                roles={roles}
                                seed={initialCustomer === null ? NO_SEED : [initialCustomer]}
                                disabled={form.processing}
                                canCreateCustomer={authPermissions.includes('CREATE_CUSTOMER')}
                                errorFor={fieldError}
                                onChange={(people) => setField('customers', people)}
                            />
                        </CardContent>
                    </Card>
                )}

                <StickyFormBar
                    summary={summary}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={
                        locating
                            ? 'Looking up the address…'
                            : editing
                              ? 'Save changes'
                              : 'Create property'
                    }
                    disabled={locating}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(cancelHref)}
                    idleLabel={editing ? 'Property loaded' : `New ${PROPERTIES.singular}`}
                    idleTone="neutral"
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}
