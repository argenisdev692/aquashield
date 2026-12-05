import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogIndex, { type CatalogIndexProps } from '@/Modules/Catalogs/components/CatalogIndex';
import { CATEGORY_PRODUCTS as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = Omit<CatalogIndexProps, 'records' | 'filters'> & {
    categoryProducts: Modules.Products.Data.CategoryProductCollectionData;
    filters: Modules.Products.Data.CategoryProductFilterData;
};

export default function CategoryProductsIndex({ categoryProducts, ...props }: Props) {
    return (
        <AppLayout title={CATALOG.title}>
            <Head title={CATALOG.title} />
            <CatalogIndex catalog={CATALOG} records={categoryProducts} {...props} />
        </AppLayout>
    );
}
