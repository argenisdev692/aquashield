/**
 * Copy, URLs and fixed lists the claim screens share. No React and no network.
 */
import { formatIsoDate } from '@/lib/date';

export type Claim = Modules.Claims.Data.ClaimData;
export type ClaimDetail = Modules.Claims.Data.ClaimDetailData;
export type Option = Shared.Application.DTOs.SelectOptionData;

export const CLAIMS = {
    singular: 'claim',
    title: 'Claims',
    description: 'Insurance claims filed for your customers.',
} as const;

/** Claim icons: brand blue on a light ground, white on the navy, always with a heavy stroke. */
export const ICON_INK = 'text-aq-accent-text dark:text-surface-0';
export const ICON_STROKE = 2.5;

/** The second action: blue line and label. */
export const OUTLINE_ACCENT =
    'border-aq-accent-text text-aq-accent-text hover:text-aq-accent-text dark:border-aq-accent-text dark:text-aq-accent-text dark:hover:text-aq-accent-text';

/** A small aqua label, for example "Optional". */
export const SOFT_TAG =
    'bg-aq-accent/15 text-aq-accent-text normal-case tracking-normal dark:bg-aq-accent/15 dark:text-aq-accent-text';

export const EXPORT_FORMATS = ['csv', 'xlsx', 'pdf'] as const;
export const DATE_RANGE_KEYS = ['created_from', 'created_to'] as const;

/** A claim date as the screens write it, for example "Mar 5, 2026"; empty when unset. */
export const day = (value: string | null): string =>
    formatIsoDate(value, 'en-US', { dateStyle: 'medium' });

export const claimUrl = (uuid?: string, tail = ''): string =>
    uuid === undefined ? `/claims${tail}` : `/claims/${uuid}${tail}`;

export const scopeSheetUrl = (claimUuid: string, tail = ''): string =>
    claimUrl(claimUuid, `/scope-sheet${tail}`);

/** The order the sheet is filled in, which is the order it prints. */
export const SCOPE_SHEET_STEPS = [
    { id: 'property', label: 'Property photos' },
    { id: 'areas', label: 'Affected areas' },
    { id: 'review', label: 'Review & register' },
] as const;

export const isDeleted = (record: { deleted_at: string | null }): boolean =>
    record.deleted_at !== null;

/** Intake order: who and where first, then the companies and the facts of the claim. */
export const STEPS = [
    { id: 'customer', label: 'Customer' },
    { id: 'property', label: 'Property' },
    { id: 'companies', label: 'Companies' },
    { id: 'details', label: 'Claim details' },
    { id: 'damage', label: 'Damage' },
    { id: 'review', label: 'Review' },
] as const;

export type StepId = (typeof STEPS)[number]['id'];

/** The two places beside the claimant; the server allows one person in each. */
export const SIGNER_ROLES = [
    { value: 'co-owner', label: 'Co-owner', key: 'co_owner' },
    { value: 'additional-signer', label: 'Additional signer', key: 'additional_signer' },
] as const;

/** The role select's "nothing to add" choice; it is never sent. */
export const ALREADY_ON_PROPERTY = 'already';

export const COMPANY_KINDS = [
    {
        key: 'insurance_company',
        label: 'Insurance company',
        nameKey: 'insurance_company_name',
        options: 'insurance-companies',
    },
    {
        key: 'public_company',
        label: 'Public adjusting company',
        nameKey: 'public_company_name',
        options: 'public-companies',
    },
    {
        key: 'mortgage_company',
        label: 'Mortgage company',
        nameKey: 'mortgage_company_name',
        options: 'mortgage-companies',
    },
] as const;

export type CompanyKind = (typeof COMPANY_KINDS)[number];

export const FIELD_LABELS: Record<string, string> = {
    customer_uuid: 'Customer',
    customer: 'Customer',
    signers: 'Additional signers',
    property_uuid: 'Property',
    property: 'Property',
    address: 'Street address',
    customer_role: 'Role on the property',
    number_of_floors: 'Number of floors',
    insurance_company: 'Insurance company',
    insurance_company_uuid: 'Insurance company',
    public_company: 'Public adjusting company',
    public_company_uuid: 'Public adjusting company',
    mortgage_company: 'Mortgage company',
    mortgage_company_uuid: 'Mortgage company',
    alliances: 'Alliance companies',
    claim_internal_id: 'Claim number',
    policy_number: 'Policy number',
    claim_status_uuid: 'Status',
    type_damage_uuid: 'Damage type',
    date_of_loss: 'Date of loss',
    claim_date: 'Claim date',
    work_date: 'Work date',
    user_ref_by_uuid: 'Referred by',
    cause_of_loss_uuids: 'Causes of loss',
    description_of_loss: 'Description of loss',
    damage_description: 'Damage description',
    scope_of_work: 'Scope of work',
    customer_reviewed: 'Customer review',
    updated_at: 'Newer changes',
};

/** The last part of a nested field, as it reads after its owner's name. */
const PART_LABELS: Record<string, string> = {
    first_name: 'first name',
    last_name: 'last name',
    email: 'email',
    cell_phone: 'mobile phone',
    role: 'role',
    phone: 'phone',
    website: 'website',
    address: 'address',
    address_2: 'apartment, suite or unit',
    city: 'city',
    state: 'state',
    zip_code: 'ZIP code',
    insurance_company_name: 'name',
    public_company_name: 'name',
    mortgage_company_name: 'name',
    alliance_company_uuid: 'company',
    assignment_date: 'assignment date',
};

/** The property fields with an input of their own; the pin and country follow the address. */
const PROPERTY_INPUTS: readonly string[] = ['address', 'address_2', 'city', 'state', 'zip_code'];

export type SignerPlace = (typeof SIGNER_ROLES)[number];

const owned = (owner: string, parts: readonly string[]): string => {
    const part = PART_LABELS[parts.at(-1) ?? ''];

    return part === undefined ? owner : `${owner} ${part}`;
};

/**
 * What a refused field is called, and the control that shows it. The server and
 * the schema name nested fields by path, and most have no control of that name.
 * `signers` are the filled places, in the order they are sent.
 */
export const errorTarget = (
    field: string,
    signers: readonly SignerPlace[],
): { label: string; control: string } => {
    const [head = field, ...rest] = field.split('.');

    if (head === 'customer') {
        return { label: owned('Customer', rest), control: 'customer_uuid' };
    }

    if (head === 'signers') {
        if (rest.length === 0) {
            return { label: 'Additional signers', control: 'co_owner' };
        }

        const place = signers[Number(rest[0])];

        return {
            label: owned(place?.label ?? 'Additional signer', rest.slice(1)),
            control: place?.key ?? 'co_owner',
        };
    }

    if (COMPANY_KINDS.some((kind) => kind.key === head)) {
        return { label: owned(FIELD_LABELS[head] ?? head, rest), control: `${head}_uuid` };
    }

    if (rest.length > 0 && head === 'property') {
        const typed = PROPERTY_INPUTS.includes(rest[0] ?? '');

        return { label: owned('Property', rest), control: typed ? field : 'property.address' };
    }

    if (rest.length > 0 && head === 'alliances') {
        const row = `Alliance ${Number(rest[0]) + 1}`;

        return { label: owned(row, rest.slice(1)), control: field };
    }

    if (head === 'cause_of_loss_uuids') {
        return { label: FIELD_LABELS[head] ?? head, control: head };
    }

    return { label: FIELD_LABELS[field] ?? field, control: field };
};

/** The list, plus the saved choices it lacks: still loading, or deleted since. */
export const withSaved = (list: Option[], saved: readonly Option[]): Option[] => [
    ...list,
    ...saved.filter((choice) => !list.some((option) => option.value === choice.value)),
];

const STEP_FIELDS: ReadonlyArray<readonly [StepId, RegExp]> = [
    ['customer', /^(customer(_uuid)?|signers)(\.|$)/],
    ['property', /^(property(_uuid)?|customer_role|number_of_floors)(\.|$)/],
    ['companies', /^(insurance_company|public_company|mortgage_company|alliances)/],
    ['damage', /^(cause_of_loss_uuids|description_of_loss|damage_description|scope_of_work)/],
    // The server's duplicate-filing refusal: no step holds the number, so it stays on the last one.
    ['review', /^(customer_reviewed|claim_internal_id)/],
];

/** Which step shows the field a validation message is about. */
export const stepOfField = (field: string): StepId =>
    STEP_FIELDS.find(([, pattern]) => pattern.test(field))?.[0] ?? 'details';
