import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ClaimWizard from '@/Modules/Claims/components/ClaimWizard';
import { claimUrl } from '@/Modules/Claims/definitions';

export default function Create({
    canAssign,
    googleMapsApiKey,
}: {
    canAssign: boolean;
    googleMapsApiKey: string;
}) {
    return (
        <AppLayout
            title="Create new claim"
            subtitle="Complete the information below to submit a new claim."
            breadcrumb={[{ label: 'Claims', href: claimUrl() }, { label: 'New claim' }]}
        >
            <Head title="New claim" />
            <ClaimWizard canAssign={canAssign} googleMapsApiKey={googleMapsApiKey} />
        </AppLayout>
    );
}
