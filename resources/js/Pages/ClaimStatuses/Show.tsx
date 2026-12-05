import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, CLAIM_STATUSES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & { claimStatus: Modules.ClaimStatuses.Data.ClaimStatusDetailData };

export default function ClaimStatusesShow({ claimStatus, ...props }: Props) {
    const title = catalogName(CATALOG, claimStatus.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={claimStatus.data} {...props} />
        </AppLayout>
    );
}
