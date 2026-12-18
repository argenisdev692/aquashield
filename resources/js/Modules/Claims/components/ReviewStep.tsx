/**
 * Step 6: everything that will be sent, one card per step, each with an Edit
 * button that goes back to that step.
 */
import { Building2, Droplet, FileText, Home, Pencil, UserRound } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { CheckboxField } from '@/Components/Forms';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { formatPhoneDisplay } from '@/lib/phone';
import {
    ALREADY_ON_PROPERTY,
    COMPANY_KINDS,
    day,
    SIGNER_ROLES,
    type Option,
    type StepId,
    OUTLINE_ACCENT,
} from '../definitions';
import { filledSigners, type ClaimFormValues, type PersonChoice } from '../schemas/claim';
import ClaimSection from './ClaimSection';
import type { ClaimFormApi } from './formApi';

export interface ReviewCatalogs {
    statuses: Option[];
    damageTypes: Option[];
    causes: Option[];
    alliances: Option[];
}

const labelOf = (options: Option[], value: string): string =>
    options.find((option) => option.value === value)?.label ?? '';

const person = (choice: PersonChoice | null): string => {
    if (choice === null) {
        return '';
    }

    return choice.draft === null
        ? choice.label
        : `${choice.label} (new) · ${choice.draft.email} · ${formatPhoneDisplay(choice.draft.cell_phone, 'US')}`;
};

const propertyLine = (values: ClaimFormValues): string => {
    if (values.property_mode === 'existing') {
        return values.property_label;
    }

    const { address, address_2, city, state, zip_code } = values.new_property;

    return [address, address_2, city, [state, zip_code].filter(Boolean).join(' ')]
        .filter(Boolean)
        .join(', ');
};

function Card({
    step,
    icon,
    title,
    rows,
    onEdit,
}: {
    step: StepId;
    icon: LucideIcon;
    title: string;
    rows: ReadonlyArray<readonly [string, string]>;
    onEdit: (step: StepId) => void;
}) {
    return (
        <ClaimSection
            icon={icon}
            title={title}
            action={
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className={OUTLINE_ACCENT}
                    aria-label={`Edit ${title.toLowerCase()}`}
                    onClick={() => onEdit(step)}
                >
                    <Pencil className="size-3.5" aria-hidden="true" />
                    Edit
                </Button>
            }
        >
            <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                {rows.map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-xs text-surface-600 dark:text-surface-300">{label}</dt>
                        <dd className="text-sm font-medium wrap-anywhere whitespace-pre-line text-surface-900 dark:text-surface-0">
                            {value === '' ? <NotSet /> : value}
                        </dd>
                    </div>
                ))}
            </dl>
        </ClaimSection>
    );
}

export default function ReviewStep({
    form,
    catalogs,
    onEdit,
}: {
    form: ClaimFormApi;
    catalogs: ReviewCatalogs;
    onEdit: (step: StepId) => void;
}) {
    const { data } = form;
    const signers = filledSigners(data);

    return (
        <div className="flex flex-col gap-4">
            <Card
                step="customer"
                icon={UserRound}
                title="Customer"
                onEdit={onEdit}
                rows={[
                    ['Customer', person(data.claimant)],
                    ...SIGNER_ROLES.map((role): [string, string] => [
                        role.label,
                        person(
                            signers.find((signer) => signer.role === role.value)?.person ?? null,
                        ),
                    ]),
                ]}
            />
            <Card
                step="property"
                icon={Home}
                title="Property"
                onEdit={onEdit}
                rows={[
                    ['Address', propertyLine(data)],
                    ['Number of floors', data.number_of_floors],
                    ...(data.property_mode === 'existing' &&
                    data.customer_role !== ALREADY_ON_PROPERTY
                        ? [
                              [
                                  "Customer's role",
                                  SIGNER_ROLES.find((role) => role.value === data.customer_role)
                                      ?.label ?? '',
                              ] as const,
                          ]
                        : []),
                ]}
            />
            <Card
                step="companies"
                icon={Building2}
                title="Companies"
                onEdit={onEdit}
                rows={[
                    ...COMPANY_KINDS.map((kind): [string, string] => [
                        kind.label,
                        data[kind.key]?.label ?? '',
                    ]),
                    [
                        'Alliance companies',
                        data.alliances
                            .map(
                                (row) =>
                                    `${labelOf(catalogs.alliances, row.alliance_company_uuid)} (${day(row.assignment_date)})`,
                            )
                            .join('\n'),
                    ],
                ]}
            />
            <Card
                step="details"
                icon={FileText}
                title="Claim details"
                onEdit={onEdit}
                rows={[
                    ['Claim number', data.claim_internal_id || 'Assigned on submit'],
                    ['Insurer claim number', data.claim_number],
                    ['Policy number', data.policy_number],
                    ['Status', labelOf(catalogs.statuses, data.claim_status_uuid)],
                    ['Damage type', labelOf(catalogs.damageTypes, data.type_damage_uuid)],
                    ['Date of loss', day(data.date_of_loss)],
                    ['Claim date', day(data.claim_date)],
                    ['Work date', day(data.work_date)],
                    ['Referred by', data.user_ref_by_label || 'You'],
                ]}
            />
            <Card
                step="damage"
                icon={Droplet}
                title="Damage"
                onEdit={onEdit}
                rows={[
                    [
                        'Causes of loss',
                        data.cause_of_loss_uuids
                            .map((uuid) => labelOf(catalogs.causes, uuid))
                            .join(', '),
                    ],
                    ['Description of loss', data.description_of_loss],
                    ['Damage description', data.damage_description],
                    ['Scope of work', data.scope_of_work],
                ]}
            />

            <CheckboxField
                name="customer_reviewed"
                label="The customer has reviewed this information"
                checked={data.customer_reviewed}
                onChange={(checked) => form.setField('customer_reviewed', checked)}
                disabled={form.disabled}
            />
        </div>
    );
}
