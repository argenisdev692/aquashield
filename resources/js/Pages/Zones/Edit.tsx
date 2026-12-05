import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, ZONES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function ZonesEdit({ zone }: { zone: Modules.Zones.Data.ZoneDetailData }) {
    const title = `Edit ${catalogName(CATALOG, zone.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={zone.data} />
        </AppLayout>
    );
}
