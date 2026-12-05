/**
 * What differs between the reference catalogues. Everything else — list,
 * form and detail behaviour — is shared, because the backend is shared too
 * (`Shared\Infrastructure\Persistence\Catalog`).
 *
 * Keys, bounds and sortable columns mirror each module's `*Validation` and
 * `*FilterData` classes. The server stays authoritative.
 */

export type CatalogResource =
    | 'alliance-companies'
    | 'category-products'
    | 'cause-of-losses'
    | 'insurance-companies'
    | 'mortgage-companies'
    | 'public-companies'
    | 'service-categories'
    | 'type-damages'
    | 'zones';

export type CatalogFieldKind = 'text' | 'textarea' | 'phone' | 'email' | 'url' | 'date' | 'select';

export interface CatalogOption {
    value: string;
    label: string;
}

export interface CatalogField {
    key: string;
    label: string;
    kind: CatalogFieldKind;
    /** Server `max:` rule; unused by dates and selects. */
    maxLength?: number;
    hint?: string;
    /** The choices of a `select`; a new record starts on the first. */
    options?: readonly CatalogOption[];
    /** Offers a `select` as a list filter, sent as `filter[key]`; names "any". */
    filterAllLabel?: string;
    /** The server's character rule for a `text` field. */
    pattern?: { regex: RegExp; message: string };
    /** Shown as a list column. */
    column?: boolean;
}

export interface CatalogDefinition {
    resource: CatalogResource;
    title: string;
    singular: string;
    plural: string;
    /** The unique natural key, always required. */
    nameKey: string;
    nameLabel: string;
    /** Every writable field except the name. */
    fields: readonly CatalogField[];
    /** The server's `sortable()` allowlist. */
    sortable: readonly string[];
    /** The record carries `created_by`. */
    hasAuthor: boolean;
    /** Under the list title, when "used when a claim is taken" is not true. */
    description?: string;
    /** Said before a delete, when the server can refuse one. */
    deleteNote?: string;
}

/** The shape every catalogue `Data` class satisfies. */
export type CatalogRecord = {
    uuid: string;
    created_at: string | null;
    updated_at: string | null;
    deleted_at: string | null;
    [key: string]: string | null | undefined;
};

export interface CatalogPage {
    data: CatalogRecord[];
    current_page: number;
    per_page: number;
    total: number;
}

const SEVERITY_OPTIONS: readonly CatalogOption[] = [
    { value: 'low', label: 'Low' },
    { value: 'medium', label: 'Medium' },
    { value: 'high', label: 'High' },
];

/** Keyed by the generated enum, so a new server case fails the type check. */
const ZONE_TYPE_LABELS: Record<Modules.Zones.Enums.ZoneType, string> = {
    interior: 'Interior',
    exterior: 'Exterior',
    roof: 'Roof',
};

const ZONE_TYPE_OPTIONS: readonly CatalogOption[] = Object.entries(ZONE_TYPE_LABELS).map(
    ([value, label]) => ({ value, label }),
);

/** A stored value the client does not know is shown as it is, never hidden. */
export const optionLabel = (field: CatalogField, value: string): string =>
    field.options?.find((option) => option.value === value)?.label ?? value;

export const catalogName = (catalog: CatalogDefinition, record: CatalogRecord): string =>
    record[catalog.nameKey] ?? '';

const companyContact = (addressMax: number): CatalogField[] => [
    { key: 'phone', label: 'Phone', kind: 'phone', maxLength: 20, column: true },
    { key: 'email', label: 'Email', kind: 'email', maxLength: 255, column: true },
    { key: 'website', label: 'Website', kind: 'url', maxLength: 255 },
    {
        key: 'address',
        label: 'Address',
        kind: addressMax > 255 ? 'textarea' : 'text',
        maxLength: addressMax,
    },
];

const describedSeverity: CatalogField[] = [
    {
        key: 'severity',
        label: 'Severity',
        kind: 'select',
        options: SEVERITY_OPTIONS,
        column: true,
    },
    {
        key: 'description',
        label: 'Description',
        kind: 'textarea',
        maxLength: 2000,
        column: true,
    },
];

export const INSURANCE_COMPANIES: CatalogDefinition = {
    resource: 'insurance-companies',
    title: 'Insurance companies',
    singular: 'insurance company',
    plural: 'insurance companies',
    nameKey: 'insurance_company_name',
    nameLabel: 'Company name',
    fields: companyContact(1000),
    sortable: ['insurance_company_name', 'email', 'created_at', 'updated_at'],
    hasAuthor: true,
};

export const PUBLIC_COMPANIES: CatalogDefinition = {
    resource: 'public-companies',
    title: 'Public companies',
    singular: 'public company',
    plural: 'public companies',
    nameKey: 'public_company_name',
    nameLabel: 'Company name',
    fields: [
        { key: 'unit', label: 'Unit', kind: 'text', maxLength: 255, column: true },
        ...companyContact(1000),
    ],
    sortable: ['public_company_name', 'email', 'created_at', 'updated_at'],
    hasAuthor: true,
};

export const ALLIANCE_COMPANIES: CatalogDefinition = {
    resource: 'alliance-companies',
    title: 'Alliance companies',
    singular: 'alliance company',
    plural: 'alliance companies',
    nameKey: 'alliance_company_name',
    nameLabel: 'Company name',
    fields: companyContact(255),
    sortable: ['alliance_company_name', 'email', 'created_at', 'updated_at'],
    hasAuthor: true,
};

export const MORTGAGE_COMPANIES: CatalogDefinition = {
    resource: 'mortgage-companies',
    title: 'Mortgage companies',
    singular: 'mortgage company',
    plural: 'mortgage companies',
    nameKey: 'mortgage_company_name',
    nameLabel: 'Company name',
    fields: [
        ...companyContact(1000),
        {
            key: 'source_url',
            label: 'Source URL',
            kind: 'url',
            maxLength: 500,
            hint: 'Where the contact details were checked.',
        },
        {
            key: 'verified_at',
            label: 'Verified on',
            kind: 'date',
            hint: 'Needs a source URL.',
            column: true,
        },
    ],
    sortable: ['mortgage_company_name', 'email', 'verified_at', 'created_at', 'updated_at'],
    hasAuthor: true,
};

export const TYPE_DAMAGES: CatalogDefinition = {
    resource: 'type-damages',
    title: 'Damage types',
    singular: 'damage type',
    plural: 'damage types',
    nameKey: 'type_damage_name',
    nameLabel: 'Damage type',
    fields: describedSeverity,
    sortable: ['type_damage_name', 'severity', 'created_at', 'updated_at'],
    hasAuthor: false,
};

export const CAUSE_OF_LOSSES: CatalogDefinition = {
    resource: 'cause-of-losses',
    title: 'Causes of loss',
    singular: 'cause of loss',
    plural: 'causes of loss',
    nameKey: 'cause_loss_name',
    nameLabel: 'Cause of loss',
    fields: describedSeverity,
    sortable: ['cause_loss_name', 'severity', 'created_at', 'updated_at'],
    hasAuthor: false,
};

export const SERVICE_CATEGORIES: CatalogDefinition = {
    resource: 'service-categories',
    title: 'Service categories',
    singular: 'service category',
    plural: 'service categories',
    nameKey: 'category',
    nameLabel: 'Category',
    fields: [{ key: 'type', label: 'Type', kind: 'text', maxLength: 255, column: true }],
    sortable: ['category', 'type', 'created_at', 'updated_at'],
    hasAuthor: true,
};

export const CATEGORY_PRODUCTS: CatalogDefinition = {
    resource: 'category-products',
    title: 'Product categories',
    singular: 'product category',
    plural: 'product categories',
    nameKey: 'category_product_name',
    nameLabel: 'Category name',
    fields: [],
    sortable: ['category_product_name', 'created_at', 'updated_at'],
    hasAuthor: false,
    description: 'Groups the price list. Each product belongs to one category.',
    // `DeleteCategoryProductsAction` refuses a category with active products.
    deleteNote:
        'A category that still has products cannot be deleted: move or delete them first. A deleted category can be restored later.',
};

export const ZONES: CatalogDefinition = {
    resource: 'zones',
    title: 'Zones',
    singular: 'zone',
    plural: 'zones',
    nameKey: 'zone_name',
    nameLabel: 'Zone name',
    fields: [
        {
            key: 'zone_type',
            label: 'Type',
            kind: 'select',
            options: ZONE_TYPE_OPTIONS,
            filterAllLabel: 'All types',
            column: true,
        },
        {
            key: 'code',
            label: 'Code',
            kind: 'text',
            maxLength: 20,
            // `alpha_dash:ascii` in `ZoneValidation`; the server upper-cases it.
            pattern: {
                regex: /^[A-Za-z0-9_-]+$/,
                message: 'Use only letters, numbers, hyphens and underscores',
            },
            hint: 'Optional. Saved in upper case.',
            column: true,
        },
        {
            key: 'description',
            label: 'Description',
            kind: 'textarea',
            maxLength: 2000,
            column: true,
        },
    ],
    sortable: ['zone_name', 'zone_type', 'code', 'created_at', 'updated_at'],
    hasAuthor: true,
};
