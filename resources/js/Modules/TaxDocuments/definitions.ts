/**
 * What the TaxDocuments screens need to name, in one place: the URLs, the words
 * for each status, and the choices on Form W-9 (Rev. March 2024). It mirrors
 * `Modules\TaxDocuments\Enums\*`; the server stays authoritative for every rule,
 * right and transition.
 */
export type Payee = Modules.TaxDocuments.Data.TaxPayeeData;
export type W9Form = Modules.TaxDocuments.Data.W9FormData;
export type W9Abilities = Modules.TaxDocuments.Data.W9FormAbilitiesData;
export type PayeeKind = Modules.TaxDocuments.Enums.PayeeKind;
export type W9Status = Modules.TaxDocuments.Enums.W9Status;
export type TaxClassification = Modules.TaxDocuments.Enums.TaxClassification;
export type TinType = Modules.TaxDocuments.Enums.TinType;
/** Line 3a: the tax classification an LLC reports as. */
export type LlcClassification = 'C' | 'S' | 'P';

export const TAX_DOCUMENTS_PATH = '/tax-documents';

export const payeeUrl = (uuid: string): string => `${TAX_DOCUMENTS_PATH}/${uuid}`;

export const newDraftUrl = (payeeUuid: string): string =>
    `${TAX_DOCUMENTS_PATH}/${payeeUuid}/w9-forms/create`;

export const draftsUrl = (payeeUuid: string): string =>
    `${TAX_DOCUMENTS_PATH}/${payeeUuid}/w9-forms`;

export const formUrl = (uuid: string, tail = ''): string =>
    `${TAX_DOCUMENTS_PATH}/w9-forms/${uuid}${tail}`;

export const PAYEE_KINDS: ReadonlyArray<{ value: PayeeKind; label: string; description: string }> =
    [
        {
            value: 'company',
            label: 'AquaShield',
            description: 'Our own W-9, named from the company data. There is only one.',
        },
        {
            value: 'vendor',
            label: 'Vendor',
            description: 'A business we pay. It signs its own form.',
        },
        {
            value: 'individual',
            label: 'Individual',
            description: 'A person we pay. They sign their own form.',
        },
    ];

export const PAYEE_KIND_LABEL: Record<PayeeKind, string> = {
    company: 'AquaShield',
    vendor: 'Vendor',
    individual: 'Individual',
};

export const STATUS_LABEL: Record<W9Status, string> = {
    draft: 'Draft',
    signed: 'Signed',
    superseded: 'Superseded',
    rejected: 'Rejected',
};

type TagVariant = 'default' | 'success' | 'warning' | 'destructive' | 'outline';

/** A status is also its word, never colour alone. */
export const STATUS_VARIANT: Record<W9Status, TagVariant> = {
    draft: 'warning',
    signed: 'success',
    superseded: 'outline',
    rejected: 'destructive',
};

/** Line 3a, in the IRS wording. A `Record` keeps it whole: a new enum case is a compile error. */
export const TAX_CLASSIFICATION_LABEL: Record<TaxClassification, string> = {
    individual: 'Individual / sole proprietor or single-member LLC',
    c_corporation: 'C corporation',
    s_corporation: 'S corporation',
    partnership: 'Partnership',
    trust_estate: 'Trust / estate',
    llc: 'Limited liability company',
    other: 'Other',
};

/** The same choices in the order of the paper form. */
export const TAX_CLASSIFICATIONS: ReadonlyArray<{ value: TaxClassification; label: string }> = (
    [
        'individual',
        'c_corporation',
        's_corporation',
        'partnership',
        'trust_estate',
        'llc',
        'other',
    ] as const satisfies readonly TaxClassification[]
).map((value) => ({ value, label: TAX_CLASSIFICATION_LABEL[value] }));

export const LLC_CLASSIFICATIONS: ReadonlyArray<{ value: LlcClassification; label: string }> = [
    { value: 'C', label: 'C – C corporation' },
    { value: 'S', label: 'S – S corporation' },
    { value: 'P', label: 'P – Partnership' },
];

export const TIN_TYPE_LABEL: Record<TinType, string> = {
    ssn: 'Social security number',
    ein: 'Employer identification number',
};

export const TIN_TYPES: ReadonlyArray<{ value: TinType; label: string }> = (
    ['ssn', 'ein'] as const satisfies readonly TinType[]
).map((value) => ({ value, label: TIN_TYPE_LABEL[value] }));

/** Shapes a taxpayer number as it is typed: `123-45-6789` or `12-3456789`. */
export const formatTin =
    (type: TinType) =>
    (value: string): string => {
        const digits = value.replace(/\D/g, '').slice(0, 9);
        const groups = type === 'ssn' ? [3, 2, 4] : [2, 7];
        const parts: string[] = [];
        let from = 0;

        for (const size of groups) {
            const part = digits.slice(from, from + size);

            if (part !== '') {
                parts.push(part);
            }

            from += size;
        }

        return parts.join('-');
    };

export interface SigningGap {
    /** The form field, for the link back to the draft. */
    field: string;
    label: string;
}

/**
 * What a draft still lacks before it can be signed. It mirrors
 * `SignW9Action::assertReady`; the server refuses an incomplete draft either
 * way, this only says so before the signer has drawn anything.
 */
export function signingGaps(form: W9Form): SigningGap[] {
    const gaps: SigningGap[] = [];
    const missing = (value: string | null): boolean => value === null || value.trim() === '';
    const need = (field: string, label: string, value: string | null): void => {
        if (missing(value)) {
            gaps.push({ field, label });
        }
    };

    need('name', 'Name', form.name);
    need('tax_classification', 'Tax classification', form.tax_classification);

    if (form.tax_classification === 'llc') {
        need('llc_classification', 'LLC tax classification', form.llc_classification);
    }

    if (form.tax_classification === 'other') {
        need('other_classification', 'Other classification', form.other_classification);
    }

    need('address', 'Address', form.address);
    need('city', 'City', form.city);
    need('state', 'State', form.state);
    need('zip_code', 'ZIP code', form.zip_code);
    need('tin_type', 'Taxpayer number type', form.tin_type);
    need('tin', 'Taxpayer number', form.masked_tin);

    return gaps;
}
