import { z } from 'zod';
import type { Property, PropertyRole } from '../definitions';

/**
 * Mirrors `Modules\Customers\Support\PropertyValidation`. "A property needs an
 * active owner" is a business rule the server owns; the schema only catches the
 * obvious mistake before the request leaves.
 *
 * `address_2` (apartment, suite, unit) is typed by hand and never filled by the
 * address search.
 */
export const PROPERTY_ADDRESS_MAX = 255;
const ZIP_CODE_PATTERN = /^[A-Za-z0-9][A-Za-z0-9 -]*$/;

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/** Seven decimals at most, as the server's `decimal:0,7`; blank means "not located". */
const coordinate = (limit: number, label: string) =>
    z
        .string()
        .trim()
        .refine((value) => value === '' || /^-?\d{1,3}(\.\d{1,7})?$/.test(value), {
            error: `${label} must be a number with up to 7 decimals`,
        })
        .refine((value) => value === '' || Math.abs(Number(value)) <= limit, {
            error: `${label} must be between -${limit} and ${limit}`,
        });

const addressFields = {
    address: z
        .string()
        .trim()
        .min(1, 'Enter the street address')
        .max(PROPERTY_ADDRESS_MAX, `${PROPERTY_ADDRESS_MAX} characters maximum`),
    address_2: z
        .string()
        .trim()
        .max(PROPERTY_ADDRESS_MAX, `${PROPERTY_ADDRESS_MAX} characters maximum`),
    city: z.string().trim().max(120, '120 characters maximum'),
    state: z.string().trim().max(60, '60 characters maximum'),
    zip_code: z
        .string()
        .trim()
        .max(20, '20 characters maximum')
        .refine((value) => value === '' || ZIP_CODE_PATTERN.test(value), {
            error: 'Use letters, numbers, spaces and hyphens only',
        }),
    country: z
        .string()
        .trim()
        .length(2, 'Use the two-letter country code, for example US')
        .regex(/^[A-Za-z]{2}$/, 'Use the two-letter country code, for example US'),
    latitude: coordinate(90, 'Latitude'),
    longitude: coordinate(180, 'Longitude'),
};

/**
 * `satisfies` rejects a role the server does not know; `RolesAreComplete` below
 * rejects a server role this list forgot, which would otherwise be offered in
 * the dropdown and then silently refused by `isPropertyRole` and the schema.
 */
export const PROPERTY_ROLES = [
    'owner',
    'co-owner',
    'additional-signer',
] as const satisfies readonly PropertyRole[];

type AssertNever<T extends never> = T;
export type RolesAreComplete = AssertNever<Exclude<PropertyRole, (typeof PROPERTY_ROLES)[number]>>;

export const isPropertyRole = (value: string | null): value is PropertyRole =>
    PROPERTY_ROLES.some((role) => role === value);

const role = z.enum(PROPERTY_ROLES, { error: 'Choose a role' });

const person = z.object({
    customer_uuid: z.string().regex(UUID, 'Choose a customer'),
    role,
});

/** The edit form changes the address only: people move through their own endpoints. */
export const propertyAddressSchema = z.object(addressFields);

const peopleList = z.array(person);

export const propertySchema = z.object({
    ...addressFields,
    customers: z
        .array(person)
        .min(1, 'Choose an owner')
        .max(PROPERTY_ROLES.length, `At most ${PROPERTY_ROLES.length} people per property`)
        .refine((people) => people.some((entry) => entry.role === 'owner'), {
            error: 'A property needs at least one owner',
        })
        .refine(
            (people) => new Set(people.map((entry) => entry.customer_uuid)).size === people.length,
            { error: 'Each person can appear once' },
        )
        .refine((people) => new Set(people.map((entry) => entry.role)).size === people.length, {
            error: 'Each role can be held by one person',
        }),
});

/** An edit carries no people: the list stays in the form data only so one form type serves both. */
const propertyEditSchema = propertyAddressSchema.extend({ customers: peopleList });

export type PropertyAddressValues = z.infer<typeof propertyAddressSchema>;
export type PropertyFormValues = z.infer<typeof propertySchema>;
export type PropertyPerson = PropertyFormValues['customers'][number];

export const propertyFormSchema = (creating: boolean): z.ZodType<PropertyFormValues> =>
    creating ? propertySchema : propertyEditSchema;

/** What an update sends: the address, never the people. */
export const addressPayload = (values: PropertyFormValues): PropertyAddressValues => ({
    address: values.address,
    address_2: values.address_2,
    city: values.city,
    state: values.state,
    zip_code: values.zip_code,
    country: values.country,
    latitude: values.latitude,
    longitude: values.longitude,
});

function addressForm(property?: Property): PropertyAddressValues {
    return {
        address: property?.address ?? '',
        address_2: property?.address2 ?? '',
        city: property?.city ?? '',
        state: property?.state ?? '',
        zip_code: property?.zip_code ?? '',
        country: property?.country ?? 'US',
        latitude: property?.latitude ?? '',
        longitude: property?.longitude ?? '',
    };
}

/** Form values for a new property (nobody, or the pre-filled owner) or the one being edited. */
export function propertyForm(
    property?: Property,
    initialCustomerUuid?: string,
): PropertyFormValues {
    return {
        ...addressForm(property),
        customers:
            property === undefined && initialCustomerUuid !== undefined
                ? [{ customer_uuid: initialCustomerUuid, role: 'owner' }]
                : [],
    };
}

/** Google gives a double; the server stores seven decimals, so round before it travels. */
export const coordinateText = (value: number | null): string =>
    value === null || !Number.isFinite(value) ? '' : value.toFixed(7);
