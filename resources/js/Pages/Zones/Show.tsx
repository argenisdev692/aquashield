import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, ZONES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & { zone: Modules.Zones.Data.ZoneDetailData };

export default function ZonesShow({ zone, ...props }: Props) {
    const title = catalogName(CATALOG, zone.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={zone.data} {...props} />
        </AppLayout>
    );
}
