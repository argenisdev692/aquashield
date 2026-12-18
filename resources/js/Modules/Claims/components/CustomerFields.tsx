/**
 * Step 1: the claimant, and the co-owner and additional signer beside them. The
 * same places and dialog flow as a new property.
 */
import { Users } from 'lucide-react';
import { useState } from 'react';
import { Tag } from '@/Components/ui/tag';
import { formatPhoneDisplay } from '@/lib/phone';
import { SIGNER_ROLES, SOFT_TAG } from '../definitions';
import { filledSigners, type PersonChoice } from '../schemas/claim';
import ChoiceRow from './ChoiceRow';
import ClaimSection from './ClaimSection';
import type { ClaimFormApi } from './formApi';
import PersonDialog from './PersonDialog';

type Place = 'claimant' | 'co_owner' | 'additional_signer';

const PLACE_TITLES: Record<Place, string> = {
    claimant: 'Customer',
    co_owner: 'Co-owner',
    additional_signer: 'Additional signer',
};

const contactLine = (person: PersonChoice | null): string =>
    person === null || person.draft === null
        ? ''
        : `${person.draft.email} · ${formatPhoneDisplay(person.draft.cell_phone, 'US')}`;

export default function CustomerFields({
    form,
    /** An update changes only the claimant, to an existing customer. */
    editing = false,
}: {
    form: ClaimFormApi;
    editing?: boolean;
}) {
    const [picking, setPicking] = useState<Place | null>(null);
    const { data } = form;
    const signers = filledSigners(data);

    const places: Place[] = ['claimant', 'co_owner', 'additional_signer'];
    const takenElsewhere = (place: Place): string[] =>
        places.flatMap((other) => {
            const uuid = data[other]?.uuid ?? '';

            return other === place || uuid === '' ? [] : [uuid];
        });

    /** The server numbers signers by their position in the request. */
    const errorOf = (place: Place): string | undefined => {
        if (place === 'claimant') {
            return (
                form.errorFor('customer_uuid') ??
                form.errorFor('customer') ??
                form.errorFor('customer.email') ??
                form.errorFor('customer.cell_phone') ??
                form.errorFor('customer.first_name') ??
                form.errorFor('customer.last_name')
            );
        }

        const role = SIGNER_ROLES.find((signer) => signer.key === place)?.value;
        const index = signers.findIndex((signer) => signer.role === role);

        return index === -1
            ? undefined
            : [
                  'customer_uuid',
                  'customer',
                  'customer.email',
                  'customer.cell_phone',
                  'customer.first_name',
                  'customer.last_name',
                  'role',
              ]
                  .map((field) => form.errorFor(`signers.${index}.${field}`))
                  .find((message) => message !== undefined);
    };

    const put = (place: Place, person: PersonChoice | null): void => {
        form.setField(place, person);
        form.clearErrors(['customer', 'customer_uuid', 'signers']);
    };

    const row = (place: Place) => (
        <ChoiceRow
            key={place}
            title={PLACE_TITLES[place]}
            required={place === 'claimant'}
            name={data[place]?.label ?? null}
            detail={contactLine(data[place])}
            isNew={data[place] !== null && data[place].draft !== null}
            error={errorOf(place)}
            field={place === 'claimant' ? 'customer_uuid' : place}
            onChoose={() => setPicking(place)}
            onRemove={place === 'claimant' && editing ? undefined : () => put(place, null)}
        />
    );

    return (
        <div className="flex flex-col gap-4">
            <ClaimSection
                icon={Users}
                title="Customer information"
                description="Select an existing customer or add a new one."
            >
                {row('claimant')}
            </ClaimSection>

            {editing ? null : (
                <ClaimSection
                    icon={Users}
                    title="Additional signers"
                    badge={<Tag className={SOFT_TAG}>Optional</Tag>}
                    description="Add a co-owner or an additional signer who should appear on the agreement."
                >
                    {row('co_owner')}
                    {row('additional_signer')}
                </ClaimSection>
            )}

            {picking === null ? null : (
                <PersonDialog
                    title={`Choose ${PLACE_TITLES[picking].toLowerCase()}`}
                    current={data[picking]}
                    excluded={takenElsewhere(picking)}
                    allowNew={!editing}
                    onPick={(person) => {
                        put(picking, person);
                        setPicking(null);
                    }}
                    onClose={() => setPicking(null)}
                />
            )}
        </div>
    );
}
