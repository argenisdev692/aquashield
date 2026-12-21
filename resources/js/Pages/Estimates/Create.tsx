import { Head } from '@inertiajs/react';
import { FormAlert } from '@/Components/Forms';
import AppLayout from '@/Layouts/AppLayout';
import EstimateForm from '@/Modules/Estimates/components/EstimateForm';
import { estimateUrl, type EstimateDetail } from '@/Modules/Estimates/definitions';

interface Props {
    claim: Shared.Application.DTOs.SelectOptionData | null;
    /** A claim was asked for, but its scope sheet is not registered or it is not theirs. */
    claimNotReady: boolean;
    parent: EstimateDetail | null;
}

export default function EstimatesCreate({ claim, claimNotReady, parent }: Props) {
    const title = parent === null ? 'New estimate' : `Supplement to ${parent.summary.number}`;

    return (
        <AppLayout
            title={title}
            breadcrumb={[{ label: 'Estimates', href: estimateUrl() }, { label: title }]}
        >
            <Head title={title} />
            <div className="flex flex-col gap-4">
                <FormAlert
                    message={
                        claimNotReady
                            ? 'That claim cannot be estimated yet: register its scope sheet first, or choose another claim.'
                            : null
                    }
                />
                {/* Keyed: another claim or parent must never inherit this draft. */}
                <EstimateForm
                    key={parent?.summary.uuid ?? claim?.value ?? 'new'}
                    claim={claim}
                    parent={parent}
                />
            </div>
        </AppLayout>
    );
}
