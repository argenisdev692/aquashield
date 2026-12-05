import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { ZONES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    zones: Modules.Zones.Data.ZoneCollectionData;
    filters: Modules.Zones.Data.ZoneFilterData;
};

export default function ZonesIndex({ zones, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={zones} {...props} />
        </AppLayout>
    );
}
