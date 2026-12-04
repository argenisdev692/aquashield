import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, CAUSE_OF_LOSSES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & { causeOfLoss: Modules.CauseOfLosses.Data.CauseOfLossDetailData };

export default function CauseOfLossesShow({ causeOfLoss, ...props }: Props) {
    const title = catalogName(CATALOG, causeOfLoss.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={causeOfLoss.data} {...props} />
        </AppLayout>
    );
}
