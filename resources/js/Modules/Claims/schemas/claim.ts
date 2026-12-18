/**
 * The claim form and its client contract. It mirrors `ClaimValidation`; the
 * server stays authoritative (uniqueness, permissions, who is on a property).
 *
 * The form keeps what the screen shows (a chosen or newly typed person, with a
 * label). The `to…Payload` functions turn that into what the server reads.
 */
import { z } from 'zod';
import { personNameSchema } from '@/lib/names';
import { phoneField } from '@/lib/phone';
import {
    ALREADY_ON_PROPERTY,
    COMPANY_KINDS,
    SIGNER_ROLES,
    type ClaimDetail,
    type StepId,
} from '../definitions';

const TEXT_MAX = 100;
export const LONG_TEXT_MAX = 5000;

const emailText = z.string().trim().max(255, '255 characters maximum');

export const newPersonSchema = z.object({
    first_name: personNameSchema('first name'),
    last_name: personNameSchema('last name'),
    email: emailText.min(1, 'Enter an email address').email('Enter a valid email address'),
    cell_phone: phoneField({ country: 'US' }).min(1, 'Enter a cell phone number'),
});

export const newCompanySchema = z.object({
    name: z.string().trim().min(1, 'Enter the company name').max(255, '255 characters maximum'),
    phone: phoneField({ country: 'US' }),
    email: z.union([z.literal(''), emailText.email('Enter a valid email address')]),
    website: z.string().trim().max(255, '255 characters maximum'),
    address: z.string().trim().max(1000, '1000 characters maximum'),
});

export type NewPerson = z.infer<typeof newPersonSchema>;
export type NewCompany = z.infer<typeof newCompanySchema>;

/** An existing record (`uuid`) or one typed in this claim (`draft`). */
export type PersonChoice = { uuid: string; draft: NewPerson | null; label: string };
export type CompanyChoice = { uuid: string; draft: NewCompany | null; label: string };

export type NewProperty = {
    address: string;
    address_2: string;
    city: string;
    state: string;
    zip_code: string;
    country: string;
    latitude: string;
    longitude: string;
};

export type Alliance = { alliance_company_uuid: string; assignment_date: string };

export type ClaimFormValues = {
    claimant: PersonChoice | null;
    co_owner: PersonChoice | null;
    additional_signer: PersonChoice | null;
    property_mode: 'existing' | 'new';
    property_uuid: string;
    property_label: string;
    new_property: NewProperty;
    customer_role: string;
    number_of_floors: string;
    insurance_company: CompanyChoice | null;
    public_company: CompanyChoice | null;
    mortgage_company: CompanyChoice | null;
    alliances: Alliance[];
    claim_internal_id: string;
    claim_number: string;
    policy_number: string;
    claim_status_uuid: string;
    type_damage_uuid: string;
    date_of_loss: string;
    claim_date: string;
    work_date: string;
    user_ref_by_uuid: string;
    user_ref_by_label: string;
    cause_of_loss_uuids: string[];
    description_of_loss: string;
    damage_description: string;
    scope_of_work: string;
    customer_reviewed: boolean;
};

export const EMPTY_PROPERTY: NewProperty = {
    address: '',
    address_2: '',
    city: '',
    state: '',
    zip_code: '',
    country: 'US',
    latitude: '',
    longitude: '',
};

export const emptyClaim = (): ClaimFormValues => ({
    claimant: null,
    co_owner: null,
    additional_signer: null,
    property_mode: 'new',
    property_uuid: '',
    property_label: '',
    new_property: EMPTY_PROPERTY,
    customer_role: ALREADY_ON_PROPERTY,
    number_of_floors: '',
    insurance_company: null,
    public_company: null,
    mortgage_company: null,
    alliances: [],
    claim_internal_id: '',
    claim_number: '',
    policy_number: '',
    claim_status_uuid: '',
    type_damage_uuid: '',
    date_of_loss: '',
    claim_date: '',
    work_date: '',
    user_ref_by_uuid: '',
    user_ref_by_label: '',
    cause_of_loss_uuids: [],
    description_of_loss: '',
    damage_description: '',
    scope_of_work: '',
    customer_reviewed: false,
});

const listed = (option: { value: string; label: string } | null): CompanyChoice | null =>
    option === null ? null : { uuid: option.value, draft: null, label: option.label };

/** The edit form, filled from the claim as the server sent it. */
export const claimValues = (claim: ClaimDetail): ClaimFormValues => {
    const { summary } = claim;

    return {
        ...emptyClaim(),
        claimant:
            summary.customer === null
                ? null
                : { uuid: summary.customer.value, draft: null, label: summary.customer.label },
        property_mode: 'existing',
        property_uuid: summary.property.value,
        property_label: summary.property.label,
        number_of_floors: claim.number_of_floors === null ? '' : String(claim.number_of_floors),
        insurance_company: listed(summary.insurance_company),
        public_company: listed(claim.public_company),
        mortgage_company: listed(claim.mortgage_company),
        alliances: claim.alliances.map((row) => ({
            alliance_company_uuid: row.alliance_company.value,
            assignment_date: row.assignment_date,
        })),
        claim_internal_id: summary.claim_internal_id,
        claim_number: summary.claim_number ?? '',
        policy_number: summary.policy_number,
        claim_status_uuid: summary.claim_status.value,
        type_damage_uuid: summary.type_damage.value,
        date_of_loss: summary.date_of_loss ?? '',
        claim_date: claim.claim_date ?? '',
        work_date: claim.work_date ?? '',
        user_ref_by_uuid: summary.referred_by.value,
        user_ref_by_label: summary.referred_by.label,
        cause_of_loss_uuids: claim.causes_of_loss.map((cause) => cause.value),
        description_of_loss: claim.description_of_loss ?? '',
        damage_description: claim.damage_description ?? '',
        scope_of_work: claim.scope_of_work ?? '',
        customer_reviewed: claim.customer_reviewed ?? false,
    };
};

type Report = (path: Array<string | number>, message: string) => void;
type Mode = 'create' | 'edit';

/** The viewer's own day, as `YYYY-MM-DD`. */
export const today = (): string => new Date().toLocaleDateString('en-CA');

const tooLong = (report: Report, field: string, value: string, max: number): void => {
    if (value.trim().length > max) {
        report([field], `${max} characters maximum`);
    }
};

const CHECKS: Record<StepId, (values: ClaimFormValues, mode: Mode, report: Report) => void> = {
    customer: (values, mode, report) => {
        if (mode === 'create' && values.claimant === null) {
            report(['customer_uuid'], 'Choose or add the customer');
        }
    },
    property: (values, mode, report) => {
        if (values.property_mode === 'new') {
            if (values.new_property.address.trim() === '') {
                report(['property', 'address'], 'Enter the street address');
            }
        } else if (values.property_uuid === '') {
            report(['property_uuid'], 'Choose the property');
        } else if (
            mode === 'create' &&
            values.claimant?.draft !== null &&
            values.claimant !== null &&
            values.customer_role === ALREADY_ON_PROPERTY
        ) {
            report(['customer_role'], 'A new customer needs a role on this property');
        }

        const floors = values.number_of_floors.trim();

        if (floors !== '' && (!/^\d{1,3}$/.test(floors) || Number(floors) > 200)) {
            report(['number_of_floors'], 'Use a whole number from 0 to 200');
        }
    },
    companies: (values, _mode, report) => {
        values.alliances.forEach((row, index) => {
            if (row.alliance_company_uuid === '') {
                report(['alliances', index, 'alliance_company_uuid'], 'Choose the company');
            } else if (
                values.alliances.findIndex(
                    (other) => other.alliance_company_uuid === row.alliance_company_uuid,
                ) !== index
            ) {
                report(['alliances', index, 'alliance_company_uuid'], 'Already added');
            }

            if (row.assignment_date === '') {
                report(['alliances', index, 'assignment_date'], 'Enter the assignment date');
            }
        });
    },
    details: (values, mode, report) => {
        if (mode === 'edit' && values.claim_internal_id.trim() === '') {
            report(['claim_internal_id'], 'Enter the claim number');
        }

        if (values.policy_number.trim() === '') {
            report(['policy_number'], 'Enter the policy number');
        }

        if (values.claim_status_uuid === '') {
            report(['claim_status_uuid'], 'Choose the status');
        }

        if (values.type_damage_uuid === '') {
            report(['type_damage_uuid'], 'Choose the damage type');
        }

        tooLong(report, 'claim_internal_id', values.claim_internal_id, TEXT_MAX);
        tooLong(report, 'claim_number', values.claim_number, TEXT_MAX);
        tooLong(report, 'policy_number', values.policy_number, TEXT_MAX);

        if (values.date_of_loss !== '' && values.date_of_loss > today()) {
            report(['date_of_loss'], 'The date of loss cannot be in the future');
        }
    },
    damage: (values, _mode, report) => {
        tooLong(report, 'description_of_loss', values.description_of_loss, LONG_TEXT_MAX);
        tooLong(report, 'damage_description', values.damage_description, LONG_TEXT_MAX);
        tooLong(report, 'scope_of_work', values.scope_of_work, LONG_TEXT_MAX);
    },
    review: (values, mode, report) => {
        for (const step of ['customer', 'property', 'companies', 'details', 'damage'] as const) {
            CHECKS[step](values, mode, report);
        }
    },
};

/** The rules of one step; `review` checks every step before the claim is sent. */
export const claimSchema = (step: StepId, mode: Mode = 'create') =>
    z.custom<ClaimFormValues>().superRefine((values, context) => {
        CHECKS[step](values, mode, (path, message) =>
            context.addIssue({ code: 'custom', path, message }),
        );
    });

/** The signer places that are filled, in the order they are sent (`signers.N`). */
export const filledSigners = (values: ClaimFormValues) =>
    SIGNER_ROLES.flatMap((role) => {
        const person = values[role.key];

        return person === null ? [] : [{ role: role.value, person }];
    });

const companyPayload = (values: ClaimFormValues, mode: Mode): Record<string, unknown> => {
    const payload: Record<string, unknown> = {};

    for (const kind of COMPANY_KINDS) {
        const choice = values[kind.key];

        if (choice === null) {
            // An update clears a company with null; a new claim just leaves it out.
            if (mode === 'edit') {
                payload[`${kind.key}_uuid`] = null;
            }
        } else if (choice.draft === null) {
            payload[`${kind.key}_uuid`] = choice.uuid;
        } else {
            const { name, ...rest } = choice.draft;
            payload[kind.key] = { [kind.nameKey]: name, ...rest };
        }
    }

    return payload;
};

const claimFields = (values: ClaimFormValues) => ({
    claim_internal_id: values.claim_internal_id,
    claim_number: values.claim_number,
    policy_number: values.policy_number,
    claim_status_uuid: values.claim_status_uuid,
    type_damage_uuid: values.type_damage_uuid,
    date_of_loss: values.date_of_loss || null,
    claim_date: values.claim_date || null,
    work_date: values.work_date || null,
    number_of_floors: values.number_of_floors || null,
    description_of_loss: values.description_of_loss,
    damage_description: values.damage_description,
    scope_of_work: values.scope_of_work,
    customer_reviewed: values.customer_reviewed,
    cause_of_loss_uuids: values.cause_of_loss_uuids,
    alliances: values.alliances,
    ...(values.user_ref_by_uuid === '' ? {} : { user_ref_by_uuid: values.user_ref_by_uuid }),
});

const propertyRole = (values: ClaimFormValues) =>
    values.property_mode === 'existing' && values.customer_role !== ALREADY_ON_PROPERTY
        ? { customer_role: values.customer_role }
        : {};

export const toCreatePayload = (values: ClaimFormValues) => {
    const { claimant } = values;
    const signers = filledSigners(values).map(({ role, person }) =>
        person.draft === null
            ? { role, customer_uuid: person.uuid }
            : { role, customer: person.draft },
    );

    return {
        ...claimFields(values),
        ...companyPayload(values, 'create'),
        ...propertyRole(values),
        ...(claimant === null
            ? {}
            : claimant.draft === null
              ? { customer_uuid: claimant.uuid }
              : { customer: claimant.draft }),
        ...(values.property_mode === 'new'
            ? { property: values.new_property }
            : { property_uuid: values.property_uuid }),
        ...(signers.length === 0 ? {} : { signers }),
    };
};

/** An update changes who and where only by picking existing records. */
export const toUpdatePayload = (
    values: ClaimFormValues,
    opened: ClaimFormValues,
    updatedAt: string | null,
) => ({
    ...claimFields(values),
    ...companyPayload(values, 'edit'),
    ...propertyRole(values),
    ...(values.claimant === null || values.claimant.uuid === opened.claimant?.uuid
        ? {}
        : { customer_uuid: values.claimant.uuid }),
    ...(values.property_uuid === opened.property_uuid
        ? {}
        : { property_uuid: values.property_uuid }),
    updated_at: updatedAt,
});
