import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, CAUSE_OF_LOSSES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function CauseOfLossesEdit({
    causeOfLoss,
}: {
    causeOfLoss: Modules.CauseOfLosses.Data.CauseOfLossDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, causeOfLoss.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={causeOfLoss.data} />
        </AppLayout>
    );
}
