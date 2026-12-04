/**
 * What differs between the seven reference catalogues. Everything else — list,
 * form and detail behaviour — is shared, because the backend is shared too
 * (`Shared\Infrastructure\Persistence\Catalog`).
 *
 * Keys, bounds and sortable columns mirror each module's `*Validation` and
 * `*FilterData` classes. The server stays authoritative.
 */

export type CatalogResource =
    | 'alliance-companies'
    | 'cause-of-losses'
    | 'insurance-companies'
    | 'mortgage-companies'
    | 'public-companies'
    | 'service-categories'
    | 'type-damages';

export type CatalogFieldKind =
    'text' | 'textarea' | 'phone' | 'email' | 'url' | 'date' | 'severity';

export interface CatalogField {
    key: string;
    label: string;
    kind: CatalogFieldKind;
    /** Server `max:` rule; unused by dates and severity. */
    maxLength?: number;
    hint?: string;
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

export const SEVERITY_OPTIONS = [
    { value: 'low', label: 'Low' },
    { value: 'medium', label: 'Medium' },
    { value: 'high', label: 'High' },
] as const;

export const severityLabel = (value: string | null | undefined): string =>
    SEVERITY_OPTIONS.find((option) => option.value === value)?.label ?? '—';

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
    { key: 'severity', label: 'Severity', kind: 'severity', column: true },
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
