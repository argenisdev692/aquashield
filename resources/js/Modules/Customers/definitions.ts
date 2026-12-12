/**
 * The Customers and Properties screens in one place: copy, export formats, URL
 * helpers and the small display rules both share. The server stays
 * authoritative for every rule, permission and route; this only names what the
 * screens link to.
 */
export type Customer = Modules.Customers.Data.CustomerData;
export type CustomerProperty = Modules.Customers.Data.CustomerPropertyData;
export type Property = Modules.Customers.Data.PropertyData;
export type PropertyCustomer = Modules.Customers.Data.PropertyCustomerData;
export type PropertyRole = Modules.Customers.Enums.PropertyRole;
/** `{ value, label }` — a role, or a customer the picker can show by name. */
export type Option = Shared.Application.DTOs.SelectOptionData;

export const CUSTOMERS = {
    title: 'Customers',
    singular: 'customer',
    description: 'The people behind every claim: contact details and the properties they hold.',
} as const;

export const PROPERTIES = {
    title: 'Properties',
    singular: 'property',
    description: 'Addresses on file, with the owners and signers who stand behind each one.',
} as const;

export const EXPORT_FORMATS = ['csv', 'xlsx', 'pdf'] as const;

/** The server rejects more people than this on a new property; more are linked one by one. */
export const MAX_PEOPLE_ON_CREATE = 10;

export const customerUrl = (uuid?: string, tail = ''): string =>
    `/customers${uuid === undefined ? '' : `/${uuid}`}${tail}`;

export const propertyUrl = (uuid?: string, tail = ''): string =>
    `/properties${uuid === undefined ? '' : `/${uuid}`}${tail}`;

/** Starts the property form from a customer's file: that person is the first owner. */
export const newPropertyForCustomerUrl = (customerUuid: string): string =>
    `${propertyUrl(undefined, '/create')}?customer=${encodeURIComponent(customerUuid)}`;

/** One person on one property: the link the ownership endpoints address. */
export const propertyPersonUrl = (propertyUuid: string, customerUuid: string): string =>
    propertyUrl(propertyUuid, `/customers/${customerUuid}`);

export const isDeleted = (record: { deleted_at: string | null }): boolean =>
    record.deleted_at !== null;

const nonEmpty = (value: string | null | undefined): value is string =>
    value !== null && value !== undefined && value.trim() !== '';

/** Up to two letters for the avatar. Never empty, so the avatar always has a face. */
export function initialsOf(name: string): string {
    const parts = name
        .split(/\s+/)
        .filter((part) => part !== '')
        .map((part) => Array.from(part)[0] ?? '');
    const letters = parts.length > 1 ? [parts[0], parts[parts.length - 1]] : parts.slice(0, 1);

    return letters.join('').toLocaleUpperCase('en-US') || '?';
}

interface AddressParts {
    address: string;
    address2: string | null;
    city: string | null;
    state: string | null;
    postal_code: string | null;
}

/** "Houston, TX 77002" — whatever part of it is on file. */
export function cityLine(parts: Pick<AddressParts, 'city' | 'state' | 'postal_code'>): string {
    const region = [parts.state, parts.postal_code].filter(nonEmpty).join(' ');

    return [parts.city, region].filter(nonEmpty).join(', ');
}

/** The whole address on one line, for a title or a label. */
export function singleLineAddress(parts: AddressParts): string {
    return [parts.address, parts.address2, cityLine(parts)].filter(nonEmpty).join(', ');
}

/**
 * Where "Open in Google Maps" goes. Coordinates win when the address was picked
 * from Google, because they pin the exact place; otherwise the typed address.
 * Always a plain link: the page never loads a map of its own.
 */
export function mapsUrl(property: Property): string {
    const query =
        nonEmpty(property.latitude) && nonEmpty(property.longitude)
            ? `${property.latitude},${property.longitude}`
            : singleLineAddress({
                  address: property.address,
                  address2: null,
                  city: property.city,
                  state: property.state,
                  postal_code: property.postal_code,
              });

    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`;
}

type TagVariant = 'success' | 'default' | 'outline';

/**
 * Colour is never the only signal: the label always travels with it. Takes a
 * `string` because the generated DTOs type `role` as one.
 */
export const roleVariant = (role: string): TagVariant =>
    role === 'owner' ? 'success' : role === 'co-owner' ? 'default' : 'outline';
