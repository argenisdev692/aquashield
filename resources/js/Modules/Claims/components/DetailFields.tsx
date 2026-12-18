/** Step 4: the numbers, status, damage type and dates of the claim. */
import { FileText } from 'lucide-react';
import { useState } from 'react';
import {
    DateField,
    FilterSelectField,
    SelectField,
    TextField,
    type SelectOption,
} from '@/Components/Forms';
import type { Option } from '../definitions';
import { searchClaimOptions } from '../hooks/claimRequests';
import { today } from '../schemas/claim';
import ClaimSection from './ClaimSection';
import type { ClaimFormApi } from './formApi';

export default function DetailFields({
    form,
    statuses,
    damageTypes,
    canAssign,
    editing = false,
    statusesLoading = false,
    damageTypesLoading = false,
}: {
    form: ClaimFormApi;
    statuses: Option[];
    damageTypes: Option[];
    canAssign: boolean;
    editing?: boolean;
    statusesLoading?: boolean;
    damageTypesLoading?: boolean;
}) {
    const [people, setPeople] = useState<SelectOption[]>([]);
    const { data, disabled } = form;

    const date = (
        field: 'date_of_loss' | 'claim_date' | 'work_date',
        label: string,
        max?: string,
    ) => (
        <DateField
            name={field}
            label={label}
            value={data[field]}
            onChange={(value) => form.setField(field, value ?? '')}
            error={form.errorFor(field)}
            disabled={disabled}
            max={max}
        />
    );

    const text = (field: 'claim_internal_id' | 'claim_number' | 'policy_number') => ({
        name: field,
        value: data[field],
        error: form.errorFor(field),
        disabled,
        maxLength: 100,
        onChange: (value: string) => form.setField(field, value),
    });

    return (
        <ClaimSection
            icon={FileText}
            title="Claim details"
            description="Policy, status and dates of the loss."
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <TextField {...text('policy_number')} label="Policy number" required />
                <TextField {...text('claim_number')} label="Insurer claim number" />
                <SelectField
                    name="claim_status_uuid"
                    label="Status"
                    value={data.claim_status_uuid || null}
                    options={statuses}
                    onChange={(value) => form.setField('claim_status_uuid', value ?? '')}
                    error={form.errorFor('claim_status_uuid')}
                    placeholder={statusesLoading ? 'Loading…' : 'Choose a status'}
                    disabled={disabled}
                    required
                />
                <SelectField
                    name="type_damage_uuid"
                    label="Damage type"
                    value={data.type_damage_uuid || null}
                    options={damageTypes}
                    onChange={(value) => form.setField('type_damage_uuid', value ?? '')}
                    error={form.errorFor('type_damage_uuid')}
                    placeholder={damageTypesLoading ? 'Loading…' : 'Choose a damage type'}
                    disabled={disabled}
                    required
                />
                {date('date_of_loss', 'Date of loss', today())}
                {date('claim_date', 'Claim date')}
                {date('work_date', 'Work date')}
                <TextField
                    {...text('claim_internal_id')}
                    label="Claim number"
                    hint={editing ? undefined : 'Leave empty to number it on submit (AQ-000123).'}
                    required={editing}
                />
                {canAssign ? (
                    <FilterSelectField
                        name="user_ref_by_uuid"
                        label="Referred by"
                        value={data.user_ref_by_uuid || null}
                        options={
                            data.user_ref_by_uuid === ''
                                ? undefined
                                : [
                                      {
                                          value: data.user_ref_by_uuid,
                                          label: data.user_ref_by_label,
                                      },
                                  ]
                        }
                        fetcher={async (query, signal) => {
                            const options = await searchClaimOptions('assignees', query, signal);
                            setPeople(options);

                            return options;
                        }}
                        onChange={(value) => {
                            const uuid = value === null ? '' : String(value);
                            form.setField('user_ref_by_uuid', uuid);
                            form.setField(
                                'user_ref_by_label',
                                String(people.find((option) => option.value === uuid)?.label ?? ''),
                            );
                        }}
                        error={form.errorFor('user_ref_by_uuid')}
                        placeholder="You"
                        searchPlaceholder="Search staff…"
                        emptyText="Nobody found."
                        disabled={disabled}
                    />
                ) : null}
            </div>
        </ClaimSection>
    );
}
