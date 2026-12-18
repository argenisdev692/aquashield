/** Step 5: what caused the loss, what was damaged and what will be done. */
import { Droplet } from 'lucide-react';
import { MultiSelectField, TextareaField } from '@/Components/Forms';
import type { Option } from '../definitions';
import { LONG_TEXT_MAX } from '../schemas/claim';
import ClaimSection from './ClaimSection';
import type { ClaimFormApi } from './formApi';

const TEXTS = [
    ['description_of_loss', 'Description of loss'],
    ['damage_description', 'Damage description'],
    ['scope_of_work', 'Scope of work'],
] as const;

export default function DamageFields({
    form,
    causes,
    loading = false,
}: {
    form: ClaimFormApi;
    causes: Option[];
    loading?: boolean;
}) {
    return (
        <ClaimSection icon={Droplet} title="Damage" description="What happened and what it needs.">
            <MultiSelectField
                name="cause_of_loss_uuids"
                label="Causes of loss"
                value={form.data.cause_of_loss_uuids}
                options={causes}
                onChange={(value) => form.setField('cause_of_loss_uuids', value)}
                error={form.errorFor('cause_of_loss_uuids')}
                placeholder={loading ? 'Loading…' : 'Choose the causes'}
                disabled={form.disabled}
            />
            {TEXTS.map(([field, label]) => (
                <TextareaField
                    key={field}
                    name={field}
                    label={label}
                    value={form.data[field]}
                    onChange={(value) => form.setField(field, value)}
                    error={form.errorFor(field)}
                    maxLength={LONG_TEXT_MAX}
                    rows={3}
                    disabled={form.disabled}
                />
            ))}
        </ClaimSection>
    );
}
