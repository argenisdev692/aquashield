import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, CLAIM_STATUSES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function ClaimStatusesEdit({
    claimStatus,
}: {
    claimStatus: Modules.ClaimStatuses.Data.ClaimStatusDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, claimStatus.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={claimStatus.data} />
        </AppLayout>
    );
}
