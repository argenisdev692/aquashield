import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { TYPE_DAMAGES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    typeDamages: Modules.TypeDamages.Data.TypeDamageCollectionData;
    filters: Modules.TypeDamages.Data.TypeDamageFilterData;
};

export default function TypeDamagesIndex({ typeDamages, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={typeDamages} {...props} />
        </AppLayout>
    );
}
