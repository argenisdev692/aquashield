import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ClaimEditForm from '@/Modules/Claims/components/ClaimEditForm';
import { claimUrl, type ClaimDetail } from '@/Modules/Claims/definitions';

export default function Edit({ claim, canAssign }: { claim: ClaimDetail; canAssign: boolean }) {
    const { summary } = claim;
    const title = `Edit claim ${summary.claim_internal_id}`;

    return (
        <AppLayout
            title={title}
            subtitle={summary.property.label}
            breadcrumb={[
                { label: 'Claims', href: claimUrl() },
                { label: summary.claim_internal_id, href: claimUrl(summary.uuid) },
                { label: 'Edit' },
            ]}
        >
            <Head title={title} />
            <ClaimEditForm claim={claim} canAssign={canAssign} />
        </AppLayout>
    );
}
