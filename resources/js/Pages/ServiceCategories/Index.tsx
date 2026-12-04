import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { SERVICE_CATEGORIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    serviceCategories: Modules.ServiceCategories.Data.ServiceCategoryCollectionData;
    filters: Modules.ServiceCategories.Data.ServiceCategoryFilterData;
};

export default function ServiceCategoriesIndex({ serviceCategories, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={serviceCategories} {...props} />
        </AppLayout>
    );
}
