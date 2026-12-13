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
export type LlcClassification = Modules.TaxDocuments.Enums.LlcClassification;

export const TAX_DOCUMENTS_PATH = '/tax-documents';

/**
 * The cases of an enum, in the order its labels are written. A `Record` must name
 * every case, so a list taken from one cannot fall behind the enum.
 */
const casesOf = <Case extends string>(labels: Record<Case, string>): Case[] =>
    Object.keys(labels) as Case[];

export const payeeUrl = (uuid: string): string => `${TAX_DOCUMENTS_PATH}/${uuid}`;

export const newDraftUrl = (payeeUuid: string): string =>
    `${TAX_DOCUMENTS_PATH}/${payeeUuid}/w9-forms/create`;

export const draftsUrl = (payeeUuid: string): string =>
    `${TAX_DOCUMENTS_PATH}/${payeeUuid}/w9-forms`;

export const formUrl = (uuid: string, tail = ''): string =>
    `${TAX_DOCUMENTS_PATH}/w9-forms/${uuid}${tail}`;

export const PAYEE_KIND_LABEL: Record<PayeeKind, string> = {
    company: 'AquaShield',
    vendor: 'Vendor',
    individual: 'Individual',
};

const PAYEE_KIND_DESCRIPTION: Record<PayeeKind, string> = {
    company: 'Our own W-9, named from the company data. There is only one.',
    vendor: 'A business we pay. It signs its own form.',
    individual: 'A person we pay. They sign their own form.',
};

export const PAYEE_KIND_CASES = casesOf(PAYEE_KIND_LABEL);

export const PAYEE_KINDS = PAYEE_KIND_CASES.map((value) => ({
    value,
    label: PAYEE_KIND_LABEL[value],
    description: PAYEE_KIND_DESCRIPTION[value],
}));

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

/** Line 3a, in the IRS wording and the order of the paper form. */
export const TAX_CLASSIFICATION_LABEL: Record<TaxClassification, string> = {
    individual: 'Individual / sole proprietor or single-member LLC',
    c_corporation: 'C corporation',
    s_corporation: 'S corporation',
    partnership: 'Partnership',
    trust_estate: 'Trust / estate',
    llc: 'Limited liability company',
    other: 'Other',
};

export const TAX_CLASSIFICATION_CASES = casesOf(TAX_CLASSIFICATION_LABEL);

export const TAX_CLASSIFICATIONS = TAX_CLASSIFICATION_CASES.map((value) => ({
    value,
    label: TAX_CLASSIFICATION_LABEL[value],
}));

const LLC_CLASSIFICATION_LABEL: Record<LlcClassification, string> = {
    C: 'C – C corporation',
    S: 'S – S corporation',
    P: 'P – Partnership',
};

export const LLC_CLASSIFICATION_CASES = casesOf(LLC_CLASSIFICATION_LABEL);

export const LLC_CLASSIFICATIONS = LLC_CLASSIFICATION_CASES.map((value) => ({
    value,
    label: LLC_CLASSIFICATION_LABEL[value],
}));

export const TIN_TYPE_LABEL: Record<TinType, string> = {
    ssn: 'Social security number',
    ein: 'Employer identification number',
};

export const TIN_TYPE_CASES = casesOf(TIN_TYPE_LABEL);

export const TIN_TYPES = TIN_TYPE_CASES.map((value) => ({ value, label: TIN_TYPE_LABEL[value] }));

/** One name for each field, wherever a screen mentions it. */
export const W9_FIELD_LABEL = {
    name: 'Name',
    business_name: 'Business name',
    tax_classification: 'Tax classification',
    llc_classification: 'LLC tax classification',
    other_classification: 'Other classification',
    has_foreign_partners: 'Foreign partners, owners or beneficiaries',
    exempt_payee_code: 'Exempt payee code',
    fatca_code: 'FATCA exemption code',
    address: 'Address',
    address_2: 'Address line 2',
    city: 'City',
    state: 'State',
    zip_code: 'ZIP code',
    requester_name_address: 'Requester’s name and address',
    account_numbers: 'Account numbers',
    tin_type: 'Type of number',
    tin: 'Taxpayer identification number',
    backup_withholding: 'Backup withholding',
    // A refusal the server words for the whole draft rather than for one field.
    status: 'Status',
} as const;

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
    /** The form field the gap is in. */
    field: keyof typeof W9_FIELD_LABEL;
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
    const need = (field: SigningGap['field'], value: string | null): void => {
        if (missing(value)) {
            gaps.push({ field, label: W9_FIELD_LABEL[field] });
        }
    };

    need('name', form.name);
    need('tax_classification', form.tax_classification);

    if (form.tax_classification === 'llc') {
        need('llc_classification', form.llc_classification);
    }

    if (form.tax_classification === 'other') {
        need('other_classification', form.other_classification);
    }

    need('address', form.address);
    need('city', form.city);
    need('state', form.state);
    need('zip_code', form.zip_code);
    need('tin_type', form.tin_type);
    need('tin', form.masked_tin);

    return gaps;
}
