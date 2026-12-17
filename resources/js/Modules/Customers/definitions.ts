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

/** The two ends of the "Added" range on both lists. */
export const ADDED_RANGE_KEYS = ['created_from', 'created_to'] as const;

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

/** `@` stays; `?` and `&` are escaped, so an address can never add recipients or a subject. */
export const mailtoHref = (email: string): string =>
    `mailto:${encodeURIComponent(email).replace('%40', '@')}`;

/** Where Cancel goes: the closest page this user may open. */
export const cancelTarget = (
    permissions: readonly string[],
    pages: readonly (readonly [permission: string, href: string])[],
): string => pages.find(([permission]) => permissions.includes(permission))?.[1] ?? '/dashboard';

/**
 * Where the current owner goes when somebody else becomes the owner: the place
 * the new owner leaves, or else the first free one. `null` means other people
 * hold both. Mirrors `SignerPlaces::take`.
 */
export function placeForPreviousOwner(
    people: readonly PropertyCustomer[],
    newOwnerUuid: string | null,
): PropertyRole | null {
    const places = ['co-owner', 'additional-signer'] as const;
    const leaving = people.find((person) => person.customer_uuid === newOwnerUuid)?.role;

    return (
        places.find((place) => place === leaving) ??
        places.find((place) => !people.some((person) => person.role === place)) ??
        null
    );
}

const PERSON_FIELD = /^customers\.(\d+)\.(customer_uuid|role)$/;

/**
 * What the property form's error summary lists. The client schema reports a
 * problem in one row twice, on the row and rolled up on `customers`: only the
 * row is listed, under a name a person can read.
 */
export function peopleSummary(
    errors: Partial<Record<string, string>>,
    rowErrors: Partial<Record<string, string>>,
    /** The place each row of the form's list fills, by index. */
    placeNames: readonly string[] = [],
): { errors: Partial<Record<string, string>>; labels: Record<string, string> } {
    const rolledUp = Object.values(rowErrors).includes(errors.customers);
    const listed = Object.entries({ ...errors, ...rowErrors }).filter(
        ([key]) => !(key === 'customers' && rolledUp),
    );
    const labels: Record<string, string> = {};

    for (const [key] of listed) {
        const match = PERSON_FIELD.exec(key);

        if (match !== null) {
            const field = match[2] === 'role' ? 'role' : 'customer';
            const row = Number(match[1]);
            labels[key] = `${placeNames[row] ?? `Person ${row + 1}`}: ${field}`;
        }
    }

    return { errors: Object.fromEntries(listed), labels };
}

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
    zip_code: string | null;
}

/** "Houston, TX 77002" — whatever part of it is on file. */
export function cityLine(parts: Pick<AddressParts, 'city' | 'state' | 'zip_code'>): string {
    const region = [parts.state, parts.zip_code].filter(nonEmpty).join(' ');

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
                  zip_code: property.zip_code,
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
